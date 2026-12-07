<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <script>
        // Estado contraído del sidebar antes del primer paint (evita parpadeo)
        try { if (localStorage.getItem('vti_sb_collapsed') === '1') document.documentElement.classList.add('sb-collapsed'); } catch (e) {}

        // Tema (claro | oscuro | sistema) y densidad (normal | compacta), por
        // navegador. Antes del primer paint, para que no destelle en claro.
        // Bootstrap 5.3 se pinta solo con data-bs-theme; lo propio del VTI,
        // con las reglas «Tema oscuro» del <style> de abajo.
        (function () {
            const leer = (k, d) => { try { return localStorage.getItem(k) || d; } catch (e) { return d; } };
            const html = document.documentElement;
            const oscuroSistema = window.matchMedia('(prefers-color-scheme: dark)');
            function aplicarTema() {
                const t = leer('vti_tema', 'claro');
                html.setAttribute('data-bs-theme', t === 'oscuro' || (t === 'sistema' && oscuroSistema.matches) ? 'dark' : 'light');
                html.dataset.vtiTema = t;
            }
            aplicarTema();
            oscuroSistema.addEventListener?.('change', aplicarTema);
            html.classList.toggle('vti-compacto', leer('vti_densidad', 'normal') === 'compacta');

            window.vtiTema = function (t) {
                try { localStorage.setItem('vti_tema', t); } catch (e) {}
                aplicarTema();
                document.dispatchEvent(new CustomEvent('vti:tema', { detail: t }));
            };
            window.vtiDensidad = function (d) {
                try { localStorage.setItem('vti_densidad', d); } catch (e) {}
                html.classList.toggle('vti-compacto', d === 'compacta');
                document.dispatchEvent(new CustomEvent('vti:densidad', { detail: d }));
            };
            // Otra pestaña cambió la preferencia: seguirla sin recargar.
            window.addEventListener('storage', (e) => {
                if (e.key === 'vti_tema') { aplicarTema(); document.dispatchEvent(new CustomEvent('vti:tema', { detail: e.newValue })); }
                if (e.key === 'vti_densidad') { html.classList.toggle('vti-compacto', e.newValue === 'compacta'); document.dispatchEvent(new CustomEvent('vti:densidad', { detail: e.newValue })); }
            });
        })();
    </script>

    <title>{{ $appNombre ?? config('app.name', 'Laravel') }}</title>
    @if(!empty($favicon))
        <link rel="icon" href="{{ $favicon }}">
        <link rel="shortcut icon" href="{{ $favicon }}">
    @endif

    <style>
        /* ── Carga entre páginas ─────────────────────────────────────────
           Ya no se tapa la pantalla: la barra fina de arriba avanza al
           instante y, si la página demora más de un segundo, aparece abajo
           una píldora «Cargando…» que no bloquea nada. Los formularios
           desactivan su botón para que no se envíen dos veces. */
        #page-loader {
            position: fixed;
            left: 50%;
            bottom: 22px;
            z-index: 9999;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 16px 9px 12px;
            border-radius: 999px;
            background: #0f2a24;
            color: #fff;
            box-shadow: 0 10px 30px -10px rgba(15,42,36,.6);
            font-size: .84rem;
            font-weight: 600;
            pointer-events: none;
            opacity: 0;
            transform: translate(-50%, 12px);
            transition: opacity .2s, transform .2s;
        }
        #page-loader.active { opacity: 1; transform: translate(-50%, 0); }
        html.vti-cargando, html.vti-cargando * { cursor: progress; }

        .loader-spinner {
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255,255,255,.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.75s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── Avisos flotantes (window.vtiAviso) ──────────────────────────── */
        .vti-avisos { position: fixed; top: calc(var(--topbar-h, 52px) + 12px); right: 16px; z-index: 1095;
                      display: flex; flex-direction: column; gap: 10px; width: min(380px, calc(100vw - 32px)); pointer-events: none; }
        .vti-aviso { pointer-events: auto; display: flex; gap: 12px; align-items: flex-start; padding: 12px 14px;
                     border-radius: 12px; background: var(--vti-superficie, #fff); color: var(--vti-tinta, #0f172a);
                     border: 1px solid var(--vti-borde, #e2e8f0); border-left: 4px solid var(--c);
                     box-shadow: 0 14px 34px -14px rgba(15,23,42,.35); font-size: .86rem; line-height: 1.4;
                     animation: aviso-entra .25s ease-out; position: relative; overflow: hidden; }
        .vti-aviso.sale { animation: aviso-sale .2s ease-in forwards; }
        .vti-aviso > i { color: var(--c); font-size: 1.1rem; line-height: 1.2; }
        .vti-aviso .txt { flex: 1; min-width: 0; overflow-wrap: anywhere; }
        .vti-aviso .txt b { display: block; margin-bottom: 2px; }
        .vti-aviso .txt ul { margin: 4px 0 0; padding-left: 18px; }
        .vti-aviso .cerrar { background: none; border: 0; color: #94a3b8; font-size: 1rem; line-height: 1; padding: 2px; cursor: pointer; }
        .vti-aviso .cerrar:hover { color: var(--vti-tinta, #0f172a); }
        .vti-aviso .tiempo { position: absolute; left: 0; bottom: 0; height: 2px; background: var(--c); opacity: .5;
                             animation: aviso-tiempo linear forwards; }
        .vti-aviso:hover .tiempo { animation-play-state: paused; }
        @keyframes aviso-entra { from { opacity: 0; transform: translateX(24px); } to { opacity: 1; transform: none; } }
        @keyframes aviso-sale { to { opacity: 0; transform: translateX(24px); } }
        @keyframes aviso-tiempo { from { width: 100%; } to { width: 0; } }
        @media (prefers-reduced-motion: reduce) { .vti-aviso, .vti-aviso.sale { animation: none; } }

        /* ── Layout: sidebar + topbar ──────────────────────────────────── */
        :root {
            --sidebar-w: 250px;
            --topbar-h: 52px;
            /* Menú lateral: verde profundo; lo activo, en lima. */
            --sidebar-bg: #0f2a24;
            --sidebar-hover: #1d3d35;
            --sidebar-active: #e6f5c8;
            --sidebar-texto: #a9c2b8;
            --sidebar-texto-fuerte: #e2eee8;
        }

        body { background: var(--vti-fondo); }
        h1, h2, h3, h4, h5, .h1, .h2, .h3, .h4, .h5, .vti-page-header h4, .vx-kpi-n, .vpn-titulo { font-family: var(--vti-letra-titulo); letter-spacing: -.015em; }

        /* Sidebar */
        .vti-sidebar {
            position: fixed;
            top: 0; left: 0; bottom: 0;
            width: var(--sidebar-w);
            background: var(--sidebar-bg);
            z-index: 1040;
            display: flex;
            flex-direction: column;
            transition: transform .25s ease;
        }

        .vti-sidebar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 16px;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: .95rem;
            border-bottom: 1px solid rgba(255,255,255,.08);
            flex-shrink: 0;
        }
        .vti-sidebar-brand:hover { color: #fff; }
        .vti-sidebar-brand img { object-fit: contain; max-width: 140px; }

        .vti-sidebar-nav {
            flex: 1;
            overflow-y: auto;
            padding: 10px 8px 20px;
        }
        .vti-sidebar-nav::-webkit-scrollbar { width: 5px; }
        .vti-sidebar-nav::-webkit-scrollbar-thumb { background: rgba(255,255,255,.15); border-radius: 4px; }

        /* Grupo (botón que colapsa) */
        .vti-nav-group { margin-bottom: 2px; }
        .vti-nav-group-toggle {
            display: flex;
            align-items: center;
            gap: 9px;
            width: 100%;
            padding: 8px 12px;
            background: none;
            border: none;
            border-radius: 8px;
            color: var(--sidebar-texto-fuerte);
            font-size: .84rem;
            font-weight: 600;
            cursor: pointer;
            text-align: left;
            transition: background .12s, color .12s;
        }
        .vti-nav-group-toggle:hover { background: var(--sidebar-hover); color: #fff; }
        .vti-nav-group-toggle .bi-chevron-down {
            margin-left: auto;
            font-size: .68rem;
            transition: transform .2s ease;
        }
        .vti-nav-group.open .vti-nav-group-toggle .bi-chevron-down { transform: rotate(180deg); }
        .vti-nav-group.open .vti-nav-group-toggle { color: #fff; }

        .vti-nav-group-items {
            display: none;
            padding: 2px 0 4px;
        }
        .vti-nav-group.open .vti-nav-group-items { display: block; }

        /* Links */
        .vti-nav-link {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 6px 12px 6px 34px;
            border-radius: 8px;
            color: var(--sidebar-texto);
            font-size: .82rem;
            text-decoration: none;
            transition: background .12s, color .12s;
            margin: 1px 0;
        }
        .vti-nav-link:hover { background: var(--sidebar-hover); color: #fff; }
        .vti-nav-link.active, .vti-nav-link.active:hover {
            background: var(--sidebar-active);
            color: #00463c;
            font-weight: 600;
        }
        .vti-nav-link i { font-size: .8rem; width: 16px; text-align: center; flex-shrink: 0; }

        /* Link de primer nivel (sin grupo) */
        .vti-nav-link.top-level { padding-left: 12px; font-weight: 600; color: var(--sidebar-texto-fuerte); font-size: .84rem; }
        .vti-nav-link.top-level:hover { color: #fff; }
        .vti-nav-link.top-level.active { color: #00463c; }

        .vti-nav-divider {
            height: 1px;
            background: rgba(255,255,255,.07);
            margin: 6px 12px;
        }

        /* Topbar */
        .vti-topbar {
            position: fixed;
            top: 0;
            left: var(--sidebar-w);
            right: 0;
            height: var(--topbar-h);
            background: var(--vti-superficie);
            border-bottom: 1px solid var(--vti-borde);
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 18px;
            z-index: 1030;
            container: topbar / inline-size;   /* el reloj se achica según el ancho real de la barra */
        }

        .vti-breadcrumb {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: .84rem;
            color: var(--vti-suave);
            flex: 1 1 0;          /* misma base que .vti-topbar-der: el reloj queda al centro */
            flex-wrap: nowrap;
            white-space: nowrap;
            overflow: hidden;
            min-width: 0;
        }
        .vti-topbar-der { flex: 1 1 0; min-width: 0; display: flex; align-items: center; justify-content: flex-end; gap: 0; }
        .vti-breadcrumb a {
            color: var(--vti-suave);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .vti-breadcrumb a:hover { color: var(--vti-marca); }
        .vti-breadcrumb .sep { color: #cbd5e1; font-size: .7rem; }
        .vti-breadcrumb .current { color: var(--vti-tinta); font-weight: 600; }

        /* Botón hamburguesa (solo móvil) */
        .vti-burger {
            display: none;
            background: none;
            border: none;
            font-size: 1.25rem;
            color: var(--vti-texto);
            padding: 4px 8px;
            cursor: pointer;
            border-radius: 6px;
        }
        .vti-burger:hover { background: var(--vti-superficie-2); }

        /* Usuario (derecha del topbar) */
        .vti-user-menu { margin-left: auto; position: relative; }
        .vti-user-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 8px;
            transition: background .12s;
        }
        .vti-user-btn:hover { background: var(--vti-superficie-2); }
        .vti-user-avatar {
            width: 30px; height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, #00463c, #00695a);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: .72rem;
            font-weight: 700;
            flex-shrink: 0;
        }
        .vti-user-name { font-size: .83rem; font-weight: 600; color: var(--vti-texto); }

        .vti-user-dropdown {
            position: absolute;
            top: calc(100% + 6px);
            right: 0;
            background: var(--vti-superficie);
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(0,0,0,.14);
            border: 1px solid var(--vti-borde);
            min-width: 200px;
            padding: 6px;
            display: none;
            z-index: 1050;
        }
        .vti-user-dropdown.show { display: block; }
        .vti-user-dropdown a {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 10px;
            border-radius: 7px;
            font-size: .84rem;
            color: var(--vti-texto);
            text-decoration: none;
        }
        .vti-user-dropdown a:hover { background: var(--vti-superficie-2); }
        .vti-user-dropdown hr { margin: 5px 4px; border-color: var(--vti-borde); }

        /* Contenido */
        .vti-main {
            margin-left: var(--sidebar-w);
            padding-top: var(--topbar-h);
            min-height: 100vh;
        }
        .vti-main-inner { padding: 1.25rem 1.25rem 2rem; }

        /* Cabecera del menú: marca + botón fijar/minimizar */
        .vti-sidebar-cab {
            display: flex;
            align-items: center;
            border-bottom: 1px solid rgba(255,255,255,.08);
            flex-shrink: 0;
        }
        .vti-sidebar-cab .vti-sidebar-brand { flex: 1 1 auto; min-width: 0; border-bottom: 0; }
        .vti-sidebar-cab .vti-sidebar-brand .sb-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .vti-fijar {
            flex: 0 0 auto;
            width: 30px; height: 30px;
            margin-right: 10px;
            align-items: center;
            justify-content: center;
            background: none;
            border: 0;
            border-radius: 8px;
            color: var(--sidebar-texto);
            font-size: .9rem;
            cursor: pointer;
            transition: background .12s, color .12s;
        }
        .vti-fijar:hover, .vti-fijar:focus-visible { background: var(--sidebar-hover); color: #fff; }
        .vti-fijar .ico-suelto { display: none; }

        /* ── Menú minimizado (solo desktop) ─────────────────────────────
           html.sb-collapsed = el usuario lo dejó minimizado (se recuerda).
           .sb-flota = desplegado por encima de la aplicación mientras el
           mouse está encima; lo pone y lo quita el script con un pequeño
           retardo, para que no se abra al pasar de largo ni se cierre por
           salirse un pixel. El contenido no se mueve: sigue a 72px. */
        @media (min-width: 992px) {
            .vti-sidebar { transition: transform .25s ease, width .18s ease, box-shadow .18s ease; }
            .vti-topbar, .vti-main { transition: left .18s ease, margin-left .18s ease; }

            html.sb-collapsed .vti-sidebar { width: 72px; }
            html.sb-collapsed .vti-topbar  { left: 72px; }
            html.sb-collapsed .vti-main    { margin-left: 72px; }

            /* Mientras cambia el ancho, nada se parte en dos líneas */
            html.sb-collapsed .vti-sidebar-nav { overflow-x: hidden; }
            html.sb-collapsed .vti-sidebar :is(.vti-nav-link, .vti-nav-group-toggle, .vti-sidebar-brand) { white-space: nowrap; }

            /* Desplegado encima del contenido */
            html.sb-collapsed .vti-sidebar.sb-flota {
                width: var(--sidebar-w);
                box-shadow: 10px 0 32px rgba(0,0,0,.28);
            }

            /* Minimizado y sin desplegar: solo íconos */
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .sb-text,
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-nav-group-items,
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-nav-group-toggle .bi-chevron-down,
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-fijar {
                display: none !important;
            }
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-nav-link.top-level,
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-nav-group-toggle {
                justify-content: center;
                padding-left: 0;
                padding-right: 0;
            }
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-sidebar-brand {
                justify-content: center;
                padding-left: 8px;
                padding-right: 8px;
            }
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-nav-group-toggle i:first-child { font-size: 1.05rem; }
            /* El grupo de la pantalla actual se marca aunque estén ocultos sus enlaces */
            html.sb-collapsed .vti-sidebar:not(.sb-flota) .vti-nav-group:has(.vti-nav-link.active) .vti-nav-group-toggle {
                background: var(--sidebar-active);
                color: #00463c;
            }

            /* Botón: fijo → «minimizar»; minimizado (desplegado) → «dejar fijo» */
            html.sb-collapsed .vti-fijar .ico-fijo   { display: none; }
            html.sb-collapsed .vti-fijar .ico-suelto { display: inline; }
        }
        /* Backdrop móvil */
        .vti-sidebar-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15,23,42,.5);
            z-index: 1039;
        }


        /* Reloj (centro del topbar).
           Es la columna del medio de un flex de tres: migas y lado derecho
           tienen la misma base (flex: 1 1 0), así que queda centrado mientras
           haya espacio, y cuando el lado derecho crece lo empuja en vez de
           quedar debajo. Antes iba en posición absoluta y se montaba sobre el
           buscador y la campana en pantallas medianas. */
        .vti-reloj {
            flex: 0 0 auto;
            padding: 0 14px;
            display: flex;
            align-items: baseline;
            gap: 8px;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            pointer-events: none;
            user-select: none;
        }
        .vti-reloj .hora {
            font-size: .95rem;
            font-weight: 700;
            color: var(--vti-tinta);
            letter-spacing: .01em;
        }
        .vti-reloj .fecha {
            font-size: .74rem;
            color: #94a3b8;
            text-transform: capitalize;
        }
        .vti-reloj .zona {
            font-size: .62rem;
            font-weight: 600;
            color: var(--vti-marca);
            background: var(--vti-marca-suave);
            border-radius: 20px;
            padding: 1px 6px;
        }
        /* Se mide la BARRA, no la pantalla: el menú lateral (abierto o
           contraído) le quita ancho, y con una media query el reloj se
           achicaba tarde. Primero se van la fecha y la zona; después, el reloj. */
        @container topbar (max-width: 1080px) {
            .vti-reloj .fecha, .vti-reloj .zona { display: none; }
        }
        @container topbar (max-width: 760px) {
            .vti-reloj { display: none; }
        }

        /* ── Responsive ─────────────────────────────────────────────── */
        @media (max-width: 991.98px) {
            .vti-sidebar { transform: translateX(-100%); }
            .vti-sidebar.show { transform: translateX(0); }
            .vti-sidebar-backdrop.show { display: block; }
            .vti-topbar { left: 0; }
            .vti-main { margin-left: 0; }
            .vti-burger { display: inline-flex; }
            .vti-user-name { display: none; }
        }

        /* ── VTI Design System ──────────────────────────────────────── */
        .vti-page { padding: 0 4px; }

        .vti-page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            gap: 1rem;
            flex-wrap: wrap;
        }
        .vti-page-header h4 {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--vti-tinta);
            margin: 0;
            white-space: nowrap;
        }

        /* Search */
        .vti-search { display: flex; gap: 6px; align-items: center; }
        .vti-search .form-control {
            border-radius: 20px;
            padding-left: 14px;
            border-color: var(--vti-borde);
            font-size: 0.83rem;
        }
        .vti-search .form-control:focus {
            border-color: var(--vti-marca-borde);
            box-shadow: 0 0 0 3px rgba(0,105,90,.14);
        }

        /* Table card wrapper */
        .vti-table-wrapper {
            background: var(--vti-superficie);
            border-radius: 14px;
            box-shadow: 0 0 0 1px var(--vti-borde), 0 1px 2px rgba(15,42,36,.04);
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
            margin-bottom: .75rem;
        }

        /* Table */
        .vti-table { margin: 0; font-size: 0.82rem; width: 100%; border-collapse: collapse; }

        .vti-table thead th {
            background: var(--vti-superficie-2);
            color: var(--vti-suave);
            border-bottom: 1px solid var(--vti-borde) !important;
            font-weight: 600;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            padding: 10px 14px;
            border: none;
            white-space: nowrap;
        }

        .vti-table tbody tr {
            border-bottom: 1px solid var(--vti-borde);
            border-left: 3px solid transparent;
            transition: background .1s ease, border-left-color .1s ease;
        }
        .vti-table tbody tr:nth-child(even) { background: #fafcfb; }
        .vti-table tbody tr:hover { background: var(--vti-marca-suave) !important; border-left-color: var(--vti-marca); }
        .vti-table tbody tr:last-child { border-bottom: none; }
        .vti-table tbody td {
            padding: 7px 14px;
            vertical-align: middle;
            border: none;
            color: var(--vti-texto);
        }

        /* Empty state */
        .vti-table .vti-empty td {
            text-align: center;
            padding: 2.5rem;
            color: #94a3b8;
            font-style: italic;
        }

        /* Action buttons */
        .vti-actions { display: flex; gap: 5px; align-items: center; }
        .vti-btn-edit, .vti-btn-delete, .vti-btn-view {
            display: inline-flex; align-items: center; justify-content: center;
            width: 28px; height: 28px;
            border-radius: 50%;
            border: none;
            cursor: pointer;
            font-size: 0.75rem;
            transition: transform .1s, box-shadow .15s;
            text-decoration: none;
        }
        .vti-btn-edit  { background: var(--vti-p-ambar, #fef3c7); color: var(--vti-p-ambar-tx, #92400e); }
        .vti-btn-edit:hover  { background: #f59e0b; color: #fff; box-shadow: 0 2px 8px rgba(245,158,11,.45); transform: translateY(-1px); }
        .vti-btn-delete { background: var(--vti-p-rojo, #fee2e2); color: var(--vti-p-rojo-tx, #991b1b); }
        .vti-btn-delete:hover { background: #ef4444; color: #fff; box-shadow: 0 2px 8px rgba(239,68,68,.45); transform: translateY(-1px); }
        .vti-btn-view  { background: var(--vti-marca-suave); color: var(--vti-marca-texto); }
        .vti-btn-view:hover  { background: #00695a; color: #fff; box-shadow: 0 2px 8px rgba(0,105,90,.4); transform: translateY(-1px); }

        /* Footer */
        .vti-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 2px 2px 8px;
            font-size: 0.8rem;
            color: var(--vti-suave);
        }
        .vti-footer .pagination { margin: 0; }

        /* ── Responsive mobile ─────────────────────────────────────── */
        @media (max-width: 767.98px) {
            .vti-main-inner { padding: .85rem .75rem 1.5rem; }

            /* Page header: apilar título + acciones */
            .vti-page-header { flex-direction: column; align-items: stretch; gap: .6rem; }
            .vti-page-header h4 { white-space: normal; }
            .vti-page-header > a.btn,
            .vti-page-header > button.btn { width: 100%; justify-content: center; }
            .vti-page-header > .d-flex { width: 100%; flex-wrap: wrap; }
            .vti-page-header > .d-flex .btn { flex: 1 1 auto; justify-content: center; }

            /* Tablas: scroll horizontal */
            .vti-table-wrapper {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                border-radius: 10px;
            }
            .vti-table th, .vti-table td { white-space: nowrap; }

            .vti-btn-edit, .vti-btn-delete, .vti-btn-view {
                width: 36px; height: 36px; font-size: .82rem;
            }

            .vti-footer { flex-direction: column; align-items: center; gap: .5rem; text-align: center; }

            .form-select[style*="width"],
            .form-control[style*="width"],
            input.form-control[style*="width"] {
                width: 100% !important;
                min-width: 0 !important;
            }

            .card-body.p-4 { padding: 1rem !important; }
            .card-body.p-3 { padding: .75rem !important; }

            .pagination .page-link { padding: .3rem .55rem; font-size: .8rem; }

            /* Breadcrumb: ocultar segmentos intermedios en pantallas chicas */
            .vti-breadcrumb .crumb-mid { display: none; }
        }

        /* ── Barra de progreso superior ─────────────────────────────── */
        #page-bar {
            position: fixed;
            top: 0; left: 0;
            height: 3px;
            width: 0%;
            background: var(--vti-marca);
            z-index: 10000;
            transition: width 0.3s ease;
            border-radius: 0 2px 2px 0;
            box-shadow: 0 0 6px rgba(0,105,90,.5);
        }

        /* ── Tema oscuro ────────────────────────────────────────────────────
           Bootstrap 5.3 se oscurece solo con data-bs-theme="dark". Aquí va lo
           del VTI: el layout, el «design system» de .vti-* y una red de
           seguridad para los colores claros escritos a mano en las vistas
           (style="background:#fff", .bg-white…). Las reglas llevan el prefijo
           [data-bs-theme=dark], que les da más peso que los <style> de cada
           vista. Lo que siga viéndose claro se corrige al pasar esa vista a
           los componentes comunes. */
        /* Paleta: verde profundo (#00463c / #00695a) como marca, lima (#e6f5c8) para lo
           activo y coral (#ff6f59) para lo urgente; grises con un toque verde. */
        :root { --vti-fondo:#f4f7f5; --vti-superficie:#fff; --vti-superficie-2:#f6f9f7; --vti-tinta:#101a17; --vti-texto:#33433e; --vti-suave:#5b6a65; --vti-borde:#dfe7e3;
                --vti-marca:#00695a; --vti-marca-fuerte:#00463c; --vti-marca-suave:#e9f4ef; --vti-marca-borde:#9fd1c2; --vti-marca-texto:#00463c; --vti-lima:#e6f5c8; --vti-coral:#ff6f59;
                --vti-letra-titulo:'Inter Tight', 'Inter', system-ui, sans-serif; }
        [data-bs-theme=dark] { --vti-fondo:#0d1714; --vti-superficie:#14211d; --vti-superficie-2:#1a2a25; --vti-tinta:#e6efe9; --vti-texto:#c5d3cd; --vti-suave:#9fb2ab; --vti-borde:#22332e;
                               --vti-marca:#3fbfa5; --vti-marca-suave:rgba(63,191,165,.13); --vti-marca-borde:#2f6f62; --vti-marca-texto:#7fd8c4;
                               --bs-body-bg:#0d1714; --bs-body-color:#c5d3cd; --bs-border-color:#22332e; --bs-secondary-bg:#1a2a25; --bs-tertiary-bg:#14211d;
                               --bs-emphasis-color:#e6efe9; --bs-heading-color:#e6efe9; color-scheme:dark; }
        [data-bs-theme=dark] .vti-sidebar { --sidebar-bg:#0a1d19; --sidebar-hover:#163029; }
        /* Pasteles de las vistas (insignias, avisos): en claro rige el color escrito en
           la vista; en oscuro, un velo del mismo tono y texto claro. */
        [data-bs-theme=dark] { --vti-p-verde:rgba(34,197,94,.15); --vti-p-verde-tx:#86efac; --vti-p-verde-bd:rgba(34,197,94,.35);
                               --vti-p-ambar:rgba(245,158,11,.15); --vti-p-ambar-tx:#fcd34d; --vti-p-ambar-bd:rgba(245,158,11,.35);
                               --vti-p-rojo:rgba(239,68,68,.15); --vti-p-rojo-tx:#fca5a5; --vti-p-rojo-bd:rgba(239,68,68,.35);
                               --vti-p-azul:rgba(14,165,233,.15); --vti-p-azul-tx:#7dd3fc; --vti-p-azul-bd:rgba(14,165,233,.35);
                               --vti-p-violeta:rgba(139,92,246,.17); --vti-p-violeta-tx:#c4b5fd; --vti-p-violeta-bd:rgba(139,92,246,.38);
                               --vti-p-naranja:rgba(249,115,22,.15); --vti-p-naranja-tx:#fdba74; --vti-p-naranja-bd:rgba(249,115,22,.35); }
        [data-bs-theme=dark] body { background:var(--vti-fondo); color:var(--vti-texto); }
        [data-bs-theme=dark] .vti-topbar { background:var(--vti-superficie); border-bottom-color:var(--vti-borde); }
        [data-bs-theme=dark] .vti-breadcrumb, [data-bs-theme=dark] .vti-breadcrumb a { color:var(--vti-suave); }
        [data-bs-theme=dark] .vti-breadcrumb .current, [data-bs-theme=dark] .vti-reloj .hora,
        [data-bs-theme=dark] .vti-user-name, [data-bs-theme=dark] .vti-page-header h4 { color:var(--vti-tinta); }
        [data-bs-theme=dark] .vti-reloj .zona { background:var(--vti-superficie-2); }
        [data-bs-theme=dark] .vti-user-btn:hover, [data-bs-theme=dark] .vti-burger:hover { background:var(--vti-superficie-2); }
        [data-bs-theme=dark] .vti-user-dropdown { background:var(--vti-superficie); border-color:var(--vti-borde); }
        [data-bs-theme=dark] .vti-user-dropdown a, [data-bs-theme=dark] .vti-user-dropdown button { color:var(--vti-texto); }
        [data-bs-theme=dark] .vti-user-dropdown a:hover, [data-bs-theme=dark] .vti-user-dropdown button:hover { background:var(--vti-superficie-2); }
        [data-bs-theme=dark] .vti-user-dropdown hr { border-color:var(--vti-borde); }
        [data-bs-theme=dark] .vti-table-wrapper { background:var(--vti-superficie); box-shadow:0 0 0 1px var(--vti-borde); }
        [data-bs-theme=dark] .vti-table thead th { background:var(--vti-superficie-2); color:var(--vti-suave); }
        [data-bs-theme=dark] .vti-table tbody tr { border-bottom-color:var(--vti-borde); }
        [data-bs-theme=dark] .vti-table tbody tr:nth-child(even) { background:var(--vti-superficie-2); }
        [data-bs-theme=dark] .vti-table tbody tr:hover { background:var(--vti-marca-suave) !important; }
        [data-bs-theme=dark] .vti-table tbody td { color:var(--vti-texto); }
        [data-bs-theme=dark] .vti-search .form-control { border-color:var(--vti-borde); }
        [data-bs-theme=dark] .vti-buscar { background:var(--vti-superficie-2); border-color:var(--vti-borde); color:var(--vti-suave); }
        [data-bs-theme=dark] .vti-buscar:hover { background:var(--vti-superficie); }
        /* Bootstrap: utilidades que en 5.3 quedan claras aunque el tema sea oscuro. */
        [data-bs-theme=dark] .bg-white, [data-bs-theme=dark] .bg-light { background-color:var(--vti-superficie) !important; }
        [data-bs-theme=dark] .text-dark, [data-bs-theme=dark] .text-black { color:var(--vti-tinta) !important; }
        /* …salvo sobre los fondos que siguen claros en oscuro (amarillo, celeste, blanco). */
        [data-bs-theme=dark] :is(.bg-warning, .bg-info, .text-bg-warning, .text-bg-info, .btn-warning, .btn-info):is(.text-dark, .text-black),
        [data-bs-theme=dark] :is(.bg-warning, .bg-info, .text-bg-warning, .text-bg-info) :is(.text-dark, .text-black) { color:#1f2d29 !important; }
        [data-bs-theme=dark] .text-primary, [data-bs-theme=dark] .link-primary { color:var(--vti-marca) !important; }
        [data-bs-theme=dark] .btn-outline-primary { --bs-btn-color:var(--vti-marca); --bs-btn-border-color:var(--vti-marca-borde); --bs-btn-hover-bg:#00695a; --bs-btn-hover-border-color:#00695a;
                                                    --bs-btn-hover-color:#fff; --bs-btn-active-bg:#00695a; --bs-btn-active-border-color:#00695a; }
        [data-bs-theme=dark] :is(.ts-control, .ts-dropdown, .ts-wrapper.single .ts-control), [data-bs-theme=dark] .ts-control input { background:var(--vti-superficie-2) !important; color:var(--vti-tinta) !important; border-color:var(--vti-borde) !important; }
        [data-bs-theme=dark] .ts-control .item, [data-bs-theme=dark] .ts-dropdown .option { color:var(--vti-tinta); }
        [data-bs-theme=dark] .ts-dropdown .active { background:var(--vti-marca-suave); color:var(--vti-tinta); }
        [data-bs-theme=dark] :is(.select2-selection, .select2-dropdown, .select2-search__field) { background:var(--vti-superficie-2) !important; color:var(--vti-tinta) !important; border-color:var(--vti-borde) !important; }
        [data-bs-theme=dark] .select2-selection__rendered { color:var(--vti-tinta) !important; }
        [data-bs-theme=dark] .select2-results__option--highlighted { background:#00695a !important; color:#fff !important; }
        [data-bs-theme=dark] .table-light, [data-bs-theme=dark] .table-light > * > * { --bs-table-bg:var(--vti-superficie-2); --bs-table-color:var(--vti-tinta); background-color:var(--vti-superficie-2); color:var(--vti-tinta); }
        [data-bs-theme=dark] .btn-light { --bs-btn-bg:var(--vti-superficie-2); --bs-btn-color:var(--vti-tinta); --bs-btn-border-color:var(--vti-borde); --bs-btn-hover-bg:#22352f; --bs-btn-hover-color:#fff; }
        /* «dark» de Bootstrap es negro sobre negro en oscuro: se invierte a gris claro. */
        [data-bs-theme=dark] .btn-outline-dark { --bs-btn-color:#cbd5e1; --bs-btn-border-color:#475569; --bs-btn-hover-bg:#334155; --bs-btn-hover-color:#fff; --bs-btn-hover-border-color:#64748b;
                                                 --bs-btn-active-bg:#e2e8f0; --bs-btn-active-color:#0f172a; --bs-btn-active-border-color:#e2e8f0; }
        [data-bs-theme=dark] .btn-dark { --bs-btn-bg:#e2e8f0; --bs-btn-color:#0f172a; --bs-btn-border-color:#e2e8f0; --bs-btn-hover-bg:#fff; --bs-btn-hover-color:#0f172a; }
        [data-bs-theme=dark] .badge.bg-dark { background-color:#475569 !important; }
        [data-bs-theme=dark] .btn-check:checked + .btn-outline-dark .badge.bg-dark { background-color:#0f172a !important; }
        [data-bs-theme=dark] .card { --bs-card-bg:var(--vti-superficie); --bs-card-border-color:var(--vti-borde); }
        [data-bs-theme=dark] .modal-content { --bs-modal-bg:var(--vti-superficie); }
        /* Red de seguridad para colores escritos a mano en style="…" (contenido,
           panel lateral y modales). Los tonos pastel de fondo pasan a un velo
           del mismo color; los de 100 (insignias con texto oscuro) se dejan. */
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="background:#fff;"], [style*="background: #fff;"], [style$="background:#fff"],
            [style*="background:#ffffff"], [style*="background:white"], [style*="background:#fafbfc"],
            [style*="background:#f8fafc"], [style*="background: #f8fafc"], [style*="background:#f1f5f9"], [style*="background: #f1f5f9"]) { background:var(--vti-superficie-2) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) [style*="background:#f0fdf4"] { background:rgba(34,197,94,.13) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="background:#fef2f2"], [style*="background:#fff5f5"]) { background:rgba(239,68,68,.13) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="background:#fffbeb"], [style*="background:#fefce8"]) { background:rgba(245,158,11,.13) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="background:#eff6ff"], [style*="background:#f0f9ff"]) { background:rgba(59,130,246,.14) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="background:#e9f4ef"], [style*="background:#e3f1eb"]) { background:var(--vti-marca-suave) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="background:#eef2ff"], [style*="background:#faf5ff"], [style*="background:#f5f3ff"]) { background:rgba(139,92,246,.14) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="background:#fff7ed"], [style*="background:#fff4ed"]) { background:rgba(249,115,22,.13) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="color:#1e293b"], [style*="color: #1e293b"], [style*="color:#0f172a"],
            [style*="color:#334155"], [style*="color:#475569"]) { color:var(--vti-tinta) !important; }
        [data-bs-theme=dark] :is(.vti-main-inner, .vpn-cuerpo, .modal) :is([style*="border:1px solid #e2e8f0"], [style*="border-color:#e2e8f0"]) { border-color:var(--vti-borde) !important; }
        /* Paleta de comandos y avisos */
        [data-bs-theme=dark] .cp-caja { background:var(--vti-superficie); }
        [data-bs-theme=dark] .cp-entrada, [data-bs-theme=dark] .cp-pie { border-color:var(--vti-borde); }
        [data-bs-theme=dark] .cp-entrada input, [data-bs-theme=dark] .cp-item, [data-bs-theme=dark] .cp-item:hover { color:var(--vti-tinta); }
        [data-bs-theme=dark] .cp-pie { background:var(--vti-superficie-2); }
        [data-bs-theme=dark] .cp-kbd { background:var(--vti-superficie-2); border-color:var(--vti-borde); color:var(--vti-suave); }
        [data-bs-theme=dark] .cp-item.sel { background:var(--vti-marca-suave); }
        [data-bs-theme=dark] .cp-item .cp-ico { background:var(--vti-superficie-2); color:var(--vti-suave); }
        [data-bs-theme=dark] .cp-item .cp-tipo { background:var(--vti-marca-suave); color:var(--vti-marca); }
        [data-bs-theme=dark] .cp-item mark { color:var(--vti-marca); }

        /* ── Vista compacta ─────────────────────────────────────────────────
           Más filas por pantalla en tablas largas: menos relleno en tablas,
           tarjetas, formularios y botones, y una letra un poco menor. */
        html.vti-compacto { font-size:15px; }
        html.vti-compacto .vti-main-inner { padding-top:calc(var(--topbar-h) + .6rem); }
        html.vti-compacto .vti-table tbody td { padding:3px 10px; }
        html.vti-compacto .vti-table thead th { padding:6px 10px; }
        html.vti-compacto .table > :not(caption) > * > * { padding:.25rem .45rem; }
        html.vti-compacto .card-body { padding:.7rem .85rem; }
        html.vti-compacto .card-header, html.vti-compacto .card-footer { padding:.45rem .85rem; }
        html.vti-compacto .form-control, html.vti-compacto .form-select { padding-top:.22rem; padding-bottom:.22rem; }
        html.vti-compacto .btn:not(.btn-lg):not(.btn-sm) { padding:.25rem .65rem; }
        html.vti-compacto .vti-page-header { margin-bottom:.6rem; }
        html.vti-compacto .mb-4 { margin-bottom:1rem !important; }

        /* Selector de tema y densidad (menú de usuario) */
        .vti-pref { padding:8px 12px 10px; }
        .vti-pref small { display:block; font-size:.7rem; font-weight:700; color:#94a3b8; margin-bottom:6px; }
        .vti-pref .seg { display:flex; background:var(--vti-superficie-2); border:1px solid var(--vti-borde); border-radius:9px; padding:2px; gap:2px; }
        .vti-pref .seg button { flex:1; border:0; background:none; color:var(--vti-suave); font-size:.76rem; font-weight:600; padding:5px 4px; border-radius:7px;
                                display:flex; align-items:center; justify-content:center; gap:4px; cursor:pointer; }
        .vti-pref .seg button[aria-pressed=true] { background:var(--vti-superficie); color:var(--vti-tinta); box-shadow:0 1px 3px rgba(15,23,42,.15); }

        /* ── Componentes comunes (resources/views/components) ─────────────
           x-panel, x-datos / x-dato, x-kpi, x-vacio, x-vistas.
           Prefijo vx-; colores con los tokens --vti-*, así el tema oscuro
           sale solo. */
        .vx-panel { background:var(--vti-superficie); border:1px solid var(--vti-borde); border-radius:14px; box-shadow:0 1px 2px rgba(15,42,36,.04); overflow:hidden; }
        .vx-panel + .vx-panel { margin-top:1rem; }
        .vx-panel-cab { display:flex; align-items:center; gap:.5rem; padding:.7rem 1rem; border-bottom:1px solid var(--vti-borde); background:var(--vti-superficie); }
        .vx-panel-cab h6 { margin:0; font-size:.8rem; font-weight:600; color:var(--vti-texto); display:flex; align-items:center; gap:.45rem; }
        .vx-panel-cab h6 i { color:var(--vti-marca); font-size:.95rem; }
        .vx-panel-acc { margin-left:auto; display:flex; gap:.4rem; align-items:center; }
        .vx-panel-cuerpo { padding:1rem; }
        .vx-datos { display:grid; grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); gap:.9rem 1.25rem; margin:0; }
        .vx-dato dt { font-size:.68rem; font-weight:600; text-transform:uppercase; letter-spacing:.06em; color:var(--vti-suave); margin-bottom:.15rem; }
        .vx-dato dd { margin:0; font-weight:600; color:var(--vti-tinta); overflow-wrap:anywhere; }
        .vx-dato dd.font-monospace { font-size:.86rem; }
        .vx-dato-completo { grid-column:1 / -1; }
        .vx-dato-completo dd { font-weight:400; }
        .vx-nada { color:var(--vti-suave); font-weight:400; }
        .vx-kpi { display:flex; align-items:center; gap:.75rem; padding:.8rem 1rem; border-radius:12px; text-decoration:none; color:inherit;
                  background:var(--vti-superficie); border:1px solid var(--vti-borde); border-top:3px solid var(--k, #94a3b8); transition:transform .12s, box-shadow .12s; }
        a.vx-kpi:hover { transform:translateY(-1px); box-shadow:0 6px 16px -8px rgba(15,42,36,.25); color:inherit; }
        .vx-kpi-ico { width:38px; height:38px; border-radius:10px; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:1.1rem;
                      color:var(--k, var(--vti-suave)); background:color-mix(in srgb, var(--k, #94a3b8) 14%, transparent); }
        .vx-kpi-txt { display:flex; flex-direction:column; min-width:0; }
        .vx-kpi-n { font-size:1.45rem; font-weight:800; line-height:1.05; color:var(--vti-tinta); font-variant-numeric:tabular-nums; }
        .vx-kpi-l { font-size:.74rem; color:var(--vti-suave); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .vx-kpi-exito { --k:#16a34a; } .vx-kpi-aviso { --k:#d97706; } .vx-kpi-peligro { --k:#dc2626; } .vx-kpi-info { --k:var(--vti-marca); }
        .vx-kpis { display:grid; grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); gap:.75rem; margin-bottom:1rem; }
        .vx-vacio { display:flex; align-items:center; justify-content:center; gap:.5rem; padding:1.4rem .5rem; color:var(--vti-suave); font-size:.86rem; }
        .vx-vacio i { font-size:1.1rem; opacity:.7; }
        /* Línea de tiempo (fichas 360°) */
        .vx-lt { list-style:none; margin:0; padding:0; position:relative; }
        .vx-lt::before { content:''; position:absolute; left:15px; top:6px; bottom:6px; width:2px; background:var(--vti-borde); }
        .vx-lt-dia { position:relative; font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--vti-suave);
                     padding:.55rem 0 .35rem 42px; }
        .vx-lt-ev { position:relative; display:flex; align-items:flex-start; gap:.7rem; padding:.3rem 0; }
        .vx-lt-ico { width:32px; height:32px; border-radius:50%; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:.85rem;
                     position:relative; z-index:1; color:var(--k, var(--vti-suave)); background:var(--vti-superficie);
                     box-shadow:0 0 0 2px var(--vti-superficie), inset 0 0 0 1.5px color-mix(in srgb, var(--k, #94a3b8) 45%, transparent); }
        .vx-lt-txt { display:flex; flex-direction:column; min-width:0; flex:1; padding-top:.3rem; }
        .vx-lt-tit { font-size:.85rem; font-weight:600; color:var(--vti-tinta); text-decoration:none; line-height:1.3; }
        a.vx-lt-tit:hover { color:var(--vti-marca); text-decoration:underline; }
        .vx-lt-det { font-size:.76rem; color:var(--vti-suave); line-height:1.35; overflow-wrap:anywhere; }
        .vx-lt-hora { font-size:.72rem; color:var(--vti-suave); font-variant-numeric:tabular-nums; padding-top:.4rem; white-space:nowrap; }
        .vx-lt-exito { --k:#16a34a; } .vx-lt-aviso { --k:#d97706; } .vx-lt-peligro { --k:#dc2626; } .vx-lt-info { --k:var(--vti-marca); }
        .vx-lt-mas { display:block; margin:.5rem 0 0 42px; border:0; background:none; padding:0; font-size:.78rem; font-weight:600; color:var(--vti-marca); }
        .vx-lt-mas:hover { text-decoration:underline; }
        .vx-chip { display:inline-flex; align-items:center; gap:.3rem; font-size:.7rem; font-weight:700; border-radius:20px; padding:.15rem .55rem; line-height:1.4;
                   color:var(--k, var(--vti-texto)); background:color-mix(in srgb, var(--k, #94a3b8) 13%, transparent); }
        .vx-chip-exito { --k:#16a34a; } .vx-chip-aviso { --k:#b45309; } .vx-chip-peligro { --k:#dc2626; } .vx-chip-info { --k:var(--vti-marca); }
        [data-bs-theme=dark] .vx-chip-aviso { --k:#f59e0b; }
        .vx-filas { list-style:none; margin:0; padding:0; }
        .vx-filas > li { display:flex; align-items:center; gap:.65rem; padding:.55rem 0; border-top:1px solid var(--vti-borde); min-width:0; }
        .vx-filas > li:first-child { border-top:0; padding-top:0; }
        .vx-filas .vx-f-ico { width:30px; height:30px; border-radius:8px; flex-shrink:0; display:flex; align-items:center; justify-content:center;
                              color:var(--k, var(--vti-texto)); background:color-mix(in srgb, var(--k, #94a3b8) 13%, transparent); }
        .vx-filas .vx-f-tx { min-width:0; flex:1; display:flex; flex-direction:column; }
        .vx-filas .vx-f-tit { font-weight:600; font-size:.86rem; color:var(--vti-tinta); text-decoration:none; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .vx-filas a.vx-f-tit:hover { color:var(--vti-marca); }
        .vx-filas .vx-f-det { font-size:.75rem; color:var(--vti-suave); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        /* Vistas guardadas y tablas vivas */
        .vx-vistas { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; margin:0 0 .75rem; }
        .vx-vistas-tit { font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--vti-suave); display:flex; align-items:center; gap:.3rem; margin-right:.2rem; }
        .vx-vista { display:inline-flex; align-items:center; gap:.3rem; font-size:.78rem; font-weight:600; border-radius:20px; padding:.22rem .7rem;
                    background:var(--vti-superficie); border:1px solid var(--vti-borde); color:var(--vti-texto); text-decoration:none; line-height:1.4; }
        .vx-vista a { color:inherit; text-decoration:none; }
        .vx-vista:hover { border-color:var(--vti-marca-borde); color:var(--vti-marca); }
        .vx-vista.activa { background:var(--vti-marca-fuerte); border-color:var(--vti-marca-fuerte); color:#fff; }
        .vx-vista-x { border:0; background:none; padding:0 0 0 .1rem; margin-right:-.3rem; color:inherit; opacity:.55; line-height:1; cursor:pointer; }
        .vx-vista-x:hover { opacity:1; }
        .vx-vista-nueva { border-style:dashed; color:var(--vti-marca); cursor:pointer; }
        .vx-vista-input { font-size:.78rem; border-radius:20px; border:1px solid var(--vti-marca); padding:.2rem .7rem; width:200px; outline:0; background:var(--vti-superficie); color:var(--vti-tinta); }
        [data-vti-vivo-zona], .vti-page { transition:opacity .15s; }
        .vx-cargando { opacity:.55; pointer-events:none; }
        [data-bs-theme=dark] .vx-vista:hover { color:var(--vti-marca); }
        [data-bs-theme=dark] .vx-vista.activa { color:#fff; background:#00695a; border-color:#00695a; }

        /* ── Panel lateral de detalle ─────────────────────────────────────
           Los enlaces con data-vti-panel abren la página de detalle a la
           derecha, sin salir del listado (script «Panel lateral», abajo). */
        .vpn-fondo { position:fixed; inset:0; z-index:1060; background:rgba(15,23,42,.28); opacity:0; pointer-events:none; transition:opacity .2s; }
        .vpn-fondo.abierto { opacity:1; pointer-events:auto; }
        .vpn { position:fixed; top:0; right:0; bottom:0; z-index:1061; width:min(760px, 96vw); background:var(--vti-fondo);
               box-shadow:-12px 0 40px rgba(15,23,42,.22); display:flex; flex-direction:column;
               transform:translateX(102%); transition:transform .25s cubic-bezier(.2,.8,.2,1); }
        .vpn.abierto { transform:none; }
        .vpn-cab { display:flex; align-items:center; gap:8px; padding:10px 12px 10px 18px; background:var(--vti-superficie);
                   border-bottom:1px solid var(--vti-borde); flex-shrink:0; }
        .vpn-titulo { flex:1; min-width:0; font-weight:700; font-size:.95rem; color:var(--vti-tinta); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .vpn-cab .vpn-btn { width:32px; height:32px; border-radius:8px; border:1px solid var(--vti-borde); background:var(--vti-superficie);
                            color:var(--vti-suave); display:inline-flex; align-items:center; justify-content:center; text-decoration:none; cursor:pointer; flex-shrink:0; }
        .vpn-cab .vpn-btn:hover:not(:disabled) { color:var(--vti-tinta); background:var(--vti-superficie-2); }
        .vpn-cab .vpn-btn:disabled { opacity:.35; cursor:default; }
        .vpn-pos { font-size:.72rem; color:var(--vti-suave); font-variant-numeric:tabular-nums; min-width:44px; text-align:center; }
        .vpn-cuerpo { flex:1; overflow:auto; padding:1rem 1rem 2rem; }
        .vpn-cuerpo .vti-page-header h4 { display:none; }       /* el título ya va en la cabecera del panel */
        .vpn-cuerpo .vti-page-header { justify-content:flex-end; }
        .vpn-cuerpo [style*="max-width"] { max-width:none !important; }
        .vpn-cuerpo .container-fluid { padding:0; }
        .vpn-esqueleto i { display:block; height:14px; border-radius:6px; margin:0 0 12px; background:linear-gradient(90deg, var(--vti-superficie-2) 25%, var(--vti-borde) 50%, var(--vti-superficie-2) 75%);
                           background-size:200% 100%; animation:vpnBrillo 1.2s infinite linear; }
        .vpn-esqueleto i.alto { height:110px; border-radius:12px; margin-bottom:18px; }
        @keyframes vpnBrillo { to { background-position:-200% 0; } }
        .vpn-error { text-align:center; color:var(--vti-suave); padding:3rem 1rem; }
        .vpn-error i { font-size:2rem; display:block; margin-bottom:.5rem; color:#f59e0b; }
        tr.vpn-actual > td { background:rgba(0,105,90,.08) !important; box-shadow:inset 0 0 0 9999px rgba(0,105,90,.04); }
        tr.vpn-actual > td:first-child { box-shadow:inset 3px 0 0 var(--vti-marca); }
        @media (prefers-reduced-motion: reduce) { .vpn, .vpn-fondo { transition:none; } .vpn-esqueleto i { animation:none; } }
    </style>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|inter-tight:600,700,800&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" />

    <!-- Scripts -->
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    {{-- Loading overlay global --}}
    <div id="page-bar"></div>
    <div id="page-loader" role="status" aria-live="polite">
        <div class="loader-spinner"></div>
        <div class="loader-text">Cargando…</div>
    </div>
    <div class="vti-avisos" id="vtiAvisos" aria-live="polite"></div>
    <script>
        /* Avisos flotantes. Cualquier vista puede usarlos:
             vtiAviso('Guardado');                              // éxito, se va solo a los 5 s
             vtiAviso('No se pudo conectar', 'error');          // queda hasta cerrarlo
             vtiAviso('Revisa', 'aviso', { titulo: '…', lista: ['…'] });
           Tipos: exito, error, aviso, info. Los mensajes de sesión
           (with('success') / with('error')) y los errores de validación
           llegan solos por aquí. */
        window.vtiAviso = function (texto, tipo = 'exito', op = {}) {
            const caja = document.getElementById('vtiAvisos');
            if (!caja) return;
            const T = { exito: ['#16a34a', 'bi-check-circle-fill'], error: ['#dc2626', 'bi-x-octagon-fill'],
                        aviso: ['#d97706', 'bi-exclamation-triangle-fill'], info: ['#00695a', 'bi-info-circle-fill'] }[tipo] || ['#00695a', 'bi-info-circle-fill'];
            const dur = op.duracion ?? (tipo === 'error' ? 0 : tipo === 'aviso' ? 8000 : 5000);   // 0: hasta cerrarlo
            const el = document.createElement('div');
            el.className = 'vti-aviso';
            el.style.setProperty('--c', T[0]);
            el.setAttribute('role', tipo === 'error' ? 'alert' : 'status');
            const icono = document.createElement('i'); icono.className = 'bi ' + T[1];
            const txt = document.createElement('div'); txt.className = 'txt';
            if (op.titulo) { const b = document.createElement('b'); b.textContent = op.titulo; txt.appendChild(b); }
            if (texto) txt.appendChild(document.createTextNode(texto));
            if (op.lista && op.lista.length) {
                const ul = document.createElement('ul');
                op.lista.forEach(x => { const li = document.createElement('li'); li.textContent = x; ul.appendChild(li); });
                txt.appendChild(ul);
            }
            const cerrar = document.createElement('button');
            cerrar.type = 'button'; cerrar.className = 'cerrar'; cerrar.setAttribute('aria-label', 'Cerrar aviso');
            cerrar.innerHTML = '<i class="bi bi-x-lg"></i>';
            el.append(icono, txt, cerrar);
            const quitar = () => { if (el.classList.contains('sale')) return; el.classList.add('sale'); setTimeout(() => el.remove(), 200); };
            cerrar.addEventListener('click', quitar);
            if (dur > 0) {
                const barra = document.createElement('span'); barra.className = 'tiempo'; barra.style.animationDuration = dur + 'ms';
                barra.addEventListener('animationend', quitar);
                el.appendChild(barra);
            }
            caja.appendChild(el);
            while (caja.children.length > 4) caja.firstElementChild.remove();
            return el;
        };
    </script>

    {{-- Modal de confirmación (genérico: eliminar, deshabilitar, habilitar, etc.) --}}
    <div class="modal fade" id="modalConfirmarEliminar" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
            <div class="modal-content border-0 shadow-lg rounded-3 overflow-hidden">
                <div class="modal-header border-0 pb-0" id="modal-confirm-header" style="background:#fff1f2">
                    <div class="d-flex align-items-center gap-3 w-100 px-1 pt-1">
                        <div id="modal-confirm-icon-wrap" style="width:44px;height:44px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                            <i id="modal-confirm-icon" class="bi bi-trash3-fill" style="font-size:1.2rem;color:#dc2626"></i>
                        </div>
                        <div>
                            <h6 class="mb-0 fw-bold" style="color:#1e293b" id="modal-confirm-title">Confirmar eliminación</h6>
                            <small class="text-muted" id="modal-confirm-subtitle">Esta acción no se puede deshacer</small>
                        </div>
                    </div>
                </div>
                <div class="modal-body pt-3 pb-2">
                    <p class="mb-0 text-center" style="color:#475569;font-size:.9rem">
                        ¿Estás seguro de que deseas
                        <span id="modal-confirm-verb">eliminar</span>
                        <strong id="modal-confirm-nombre" class="text-dark"></strong>?
                    </p>
                </div>
                <div class="modal-footer border-0 pt-1 gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-4"
                            data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i>Cancelar
                    </button>
                    <button type="button" class="btn btn-danger btn-sm px-4" id="modal-confirm-btn">
                        <i id="modal-confirm-btn-icon" class="bi bi-trash3-fill me-1"></i>
                        <span id="modal-confirm-btn-text">Sí, eliminar</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    @auth
    {{-- ════════════════════════════ SIDEBAR ════════════════════════════ --}}
    <div class="vti-sidebar-backdrop" id="sidebarBackdrop"></div>
    <aside class="vti-sidebar" id="vtiSidebar">

        <div class="vti-sidebar-cab">
        <a class="vti-sidebar-brand" href="{{ url('/home') }}">
            @if(!empty($appLogo))
                <img src="{{ $appLogo }}" height="28" alt="Logo">
            @else
                <span class="d-inline-flex align-items-center justify-content-center rounded-2"
                      style="width:28px;height:28px;background:linear-gradient(135deg,#00463c,#00695a);flex-shrink:0">
                    <i class="bi bi-building-check" style="font-size:.9rem;color:#fff"></i>
                </span>
            @endif
            <span class="sb-text">{{ $appNombre ?? config('app.name', 'Laravel') }}</span>
        </a>
        <button type="button" class="vti-fijar d-none d-lg-flex" id="sidebarCollapseBtn" title="Minimizar menú" aria-label="Minimizar menú">
            <i class="bi bi-pin-angle-fill ico-fijo"></i><i class="bi bi-pin-angle ico-suelto"></i>
        </button>
        </div>

        @php $ta = fn(string $r) => auth()->user()->tieneAcceso($r); @endphp
        <nav class="vti-sidebar-nav">

            <a href="{{ url('/home') }}" class="vti-nav-link top-level {{ request()->is('home') || request()->is('/') ? 'active' : '' }}">
                <i class="bi bi-house-fill"></i><span class="sb-text">Inicio</span>
            </a>

            <div class="vti-nav-divider"></div>

            {{-- ── Facturación ── --}}
            @if($ta('facturas.index') || $ta('entregas_facturas.index') || $ta('servicios.index') || $ta('familias.index') || $ta('empresas.index') || $ta('companias.index') || $ta('cuentas_contables.index'))
            <div class="vti-nav-group" data-group="facturacion">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-receipt-cutoff"></i><span class="sb-text">Facturación</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    @if($ta('facturas.index'))
                    <a href="{{ route('facturas.pendientes') }}" class="vti-nav-link {{ request()->routeIs('facturas.pendientes') ? 'active' : '' }}">
                        <i class="bi bi-hourglass-split"></i>Facturas Pendientes
                    </a>
                    <a href="{{ route('facturas.index') }}" class="vti-nav-link {{ request()->routeIs('facturas.index', 'facturas.create', 'facturas.edit', 'facturas.show') ? 'active' : '' }}">
                        <i class="bi bi-receipt"></i>Facturas
                    </a>
                    <a href="{{ route('facturas.resumen') }}" class="vti-nav-link {{ request()->routeIs('facturas.resumen') ? 'active' : '' }}">
                        <i class="bi bi-bar-chart-line"></i>Resumen por Cuenta
                    </a>
                    <a href="{{ route('facturas.resumen_servicios') }}" class="vti-nav-link {{ request()->routeIs('facturas.resumen_servicios') ? 'active' : '' }}">
                        <i class="bi bi-grid-3x3-gap"></i>Resumen por Servicio
                    </a>
                    @endif
                    @if($ta('entregas_facturas.index'))
                    <a href="{{ route('entregas_facturas.index') }}" class="vti-nav-link {{ request()->routeIs('entregas_facturas.*') ? 'active' : '' }}">
                        <i class="bi bi-box-arrow-up-right"></i>Entregas de Facturas
                    </a>
                    @endif
                    @if($ta('servicios.index') || $ta('familias.index') || $ta('empresas.index') || $ta('companias.index') || $ta('cuentas_contables.index'))
                    <div class="vti-nav-divider"></div>
                    @endif
                    @if($ta('servicios.index'))
                    <a href="{{ route('servicios.index') }}" class="vti-nav-link {{ request()->routeIs('servicios.*') ? 'active' : '' }}">
                        <i class="bi bi-grid"></i>Servicios
                    </a>
                    @endif
                    @if($ta('familias.index'))
                    <a href="{{ route('familias.index') }}" class="vti-nav-link {{ request()->routeIs('familias.*') ? 'active' : '' }}">
                        <i class="bi bi-collection"></i>Familias
                    </a>
                    @endif
                    @if($ta('empresas.index'))
                    <a href="{{ route('empresas.index') }}" class="vti-nav-link {{ request()->routeIs('empresas.*') ? 'active' : '' }}">
                        <i class="bi bi-building"></i>Empresas
                    </a>
                    @endif
                    @if($ta('companias.index'))
                    <a href="{{ route('companias.index') }}" class="vti-nav-link {{ request()->routeIs('companias.*') ? 'active' : '' }}">
                        <i class="bi bi-buildings"></i>Compañías
                    </a>
                    @endif
                    @if($ta('cuentas_contables.index'))
                    <a href="{{ route('cuentas_contables.index') }}" class="vti-nav-link {{ request()->routeIs('cuentas_contables.*') ? 'active' : '' }}">
                        <i class="bi bi-journal-bookmark"></i>Cuentas Contables
                    </a>
                    @endif
                </div>
            </div>
            @endif

            {{-- ── Telefonía ── --}}
            @if($ta('lineas_telefonicas.index') || $ta('roamings.index') || $ta('equipos.index') || $ta('emisores.index') || $ta('usuarios_telefonicos.index') || $ta('ubicaciones.index') || $ta('marcas.index') || $ta('aparatos.index') || $ta('centros_costo.index') || $ta('importaciones_movistar.index') || $ta('importaciones_entel.index') || $ta('importaciones_wom.index') || $ta('informes.telefonia') || $ta('actas_entrega_telefono.index') || $ta('actas_devolucion_telefono.index'))
            <div class="vti-nav-group" data-group="telefonia">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-phone"></i><span class="sb-text">Telefonía</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    @if($ta('lineas_telefonicas.index'))
                    <a href="{{ route('lineas_telefonicas.index') }}" class="vti-nav-link {{ request()->routeIs('lineas_telefonicas.*') ? 'active' : '' }}">
                        <i class="bi bi-telephone-fill"></i>Líneas Telefónicas
                    </a>
                    @endif
                    @if($ta('roamings.index'))
                    <a href="{{ route('roamings.index') }}" class="vti-nav-link {{ request()->routeIs('roamings.*') ? 'active' : '' }}">
                        <i class="bi bi-globe-americas"></i>Roamings
                    </a>
                    @endif
                    @if($ta('equipos.index'))
                    <a href="{{ route('equipos.index') }}" class="vti-nav-link {{ request()->routeIs('equipos.*') ? 'active' : '' }}">
                        <i class="bi bi-phone-fill"></i>Equipos
                    </a>
                    @endif
                    @if($ta('lineas_telefonicas.index') || $ta('roamings.index'))
                    <div class="vti-nav-divider"></div>
                    @endif
                    @if($ta('emisores.index'))
                    <a href="{{ route('emisores.index') }}" class="vti-nav-link {{ request()->routeIs('emisores.*') ? 'active' : '' }}">
                        <i class="bi bi-broadcast"></i>Emisores
                    </a>
                    @endif
                    @if($ta('usuarios_telefonicos.index'))
                    <a href="{{ route('usuarios_telefonicos.index') }}" class="vti-nav-link {{ request()->routeIs('usuarios_telefonicos.*') ? 'active' : '' }}">
                        <i class="bi bi-person-fill"></i>Usuarios
                    </a>
                    @endif
                    @if($ta('ubicaciones.index'))
                    <a href="{{ route('ubicaciones.index') }}" class="vti-nav-link {{ request()->routeIs('ubicaciones.*') ? 'active' : '' }}">
                        <i class="bi bi-geo-alt-fill"></i>Ubicaciones
                    </a>
                    @endif
                    @if($ta('marcas.index'))
                    <a href="{{ route('marcas.index') }}" class="vti-nav-link {{ request()->routeIs('marcas.*') ? 'active' : '' }}">
                        <i class="bi bi-tag-fill"></i>Marcas
                    </a>
                    @endif
                    @if($ta('aparatos.index'))
                    <a href="{{ route('aparatos.index') }}" class="vti-nav-link {{ request()->routeIs('aparatos.*') ? 'active' : '' }}">
                        <i class="bi bi-phone-fill"></i>Aparatos
                    </a>
                    @endif
                    @if($ta('centros_costo.index'))
                    <a href="{{ route('centros_costo.index') }}" class="vti-nav-link {{ request()->routeIs('centros_costo.*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-2-fill"></i>Centros de Costo
                    </a>
                    @endif
                    @if($ta('importaciones_movistar.index') || $ta('importaciones_entel.index') || $ta('importaciones_wom.index'))
                    <div class="vti-nav-divider"></div>
                    @endif
                    @if($ta('importaciones_movistar.index'))
                    <a href="{{ route('importaciones_movistar.index') }}" class="vti-nav-link {{ request()->routeIs('importaciones_movistar.*') ? 'active' : '' }}">
                        <i class="bi bi-cloud-upload"></i>Imp. Movistar
                    </a>
                    @endif
                    @if($ta('importaciones_entel.index'))
                    <a href="{{ route('importaciones_entel.index') }}" class="vti-nav-link {{ request()->routeIs('importaciones_entel.*') ? 'active' : '' }}">
                        <i class="bi bi-cloud-upload"></i>Imp. Entel
                    </a>
                    @endif
                    @if($ta('importaciones_wom.index'))
                    <a href="{{ route('importaciones_wom.index') }}" class="vti-nav-link {{ request()->routeIs('importaciones_wom.*') ? 'active' : '' }}">
                        <i class="bi bi-cloud-upload" style="color:#a78bfa"></i>Imp. WOM
                    </a>
                    @endif
                    @if($ta('informes.telefonia') || $ta('actas_entrega_telefono.index') || $ta('actas_devolucion_telefono.index'))
                    <div class="vti-nav-divider"></div>
                    @endif
                    @if($ta('informes.telefonia'))
                    <a href="{{ route('informes.telefonia') }}" class="vti-nav-link {{ request()->routeIs('informes.telefonia') ? 'active' : '' }}">
                        <i class="bi bi-bar-chart-fill"></i>Informe Telefonía
                    </a>
                    @endif
                    @if($ta('actas_entrega_telefono.index'))
                    <a href="{{ route('actas_entrega_telefono.index') }}" class="vti-nav-link {{ request()->routeIs('actas_entrega_telefono.*') ? 'active' : '' }}">
                        <i class="bi bi-file-earmark-text-fill"></i>Actas de Entrega
                    </a>
                    @endif
                    @if($ta('actas_devolucion_telefono.index'))
                    <a href="{{ route('actas_devolucion_telefono.index') }}" class="vti-nav-link {{ request()->routeIs('actas_devolucion_telefono.*') ? 'active' : '' }}">
                        <i class="bi bi-box-arrow-in-left"></i>Actas de Devolución
                    </a>
                    @endif
                </div>
            </div>
            @endif

            {{-- ── Inventario TI ── --}}
            {{-- Un solo módulo para los dos dominios: el dominio se elige
                 dentro de cada sección, no en el menú. --}}
            @if(auth()->user()->can('acceso_inventario') || auth()->user()->can('acceso_licencias'))
            <div class="vti-nav-group" data-group="inventario">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-pc-display"></i><span class="sb-text">Inventario TI</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    @can('acceso_inventario')
                    <a href="{{ route('inventario.elegir.dashboard') }}" class="vti-nav-link {{ request()->routeIs('inventario.*.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-speedometer2"></i>Dashboard
                    </a>
                    <a href="{{ route('inventario.elegir.equipos') }}" class="vti-nav-link {{ request()->routeIs('inventario.*.equipos*') ? 'active' : '' }}">
                        <i class="bi bi-display-fill"></i>Equipos
                    </a>
                    <a href="{{ route('inventario.elegir.cruce') }}" class="vti-nav-link {{ request()->routeIs('inventario.*.cruce*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-3"></i>Cruce AD ↔ GLPI
                    </a>
                    <a href="{{ route('inventario.elegir.actas') }}" class="vti-nav-link {{ request()->routeIs('inventario.*.actas*') ? 'active' : '' }}">
                        <i class="bi bi-file-earmark-text-fill"></i>Actas de Entrega
                    </a>
                    @endcan
                    @can('acceso_licencias')
                    <a href="{{ route('licencias.index') }}" class="vti-nav-link {{ request()->routeIs('licencias.*') ? 'active' : '' }}">
                        <i class="bi bi-key-fill"></i>Licencias
                    </a>
                    @endcan
                </div>
            </div>
            @endif

            {{-- ── Redes / DHCP ── --}}
            @if($ta('dhcp.dashboard'))
            <div class="vti-nav-group" data-group="dhcp">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-hdd-network"></i><span class="sb-text">Redes / DHCP</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    <a href="{{ route('dhcp.dashboard') }}" class="vti-nav-link {{ request()->routeIs('dhcp.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-speedometer2"></i>Panel
                    </a>
                    <a href="{{ route('dhcp.reservas') }}" class="vti-nav-link {{ request()->routeIs('dhcp.reservas') ? 'active' : '' }}">
                        <i class="bi bi-list-ul"></i>Reservas
                    </a>
                    <a href="{{ route('dhcp.configuracion') }}" class="vti-nav-link {{ request()->routeIs('dhcp.configuracion') ? 'active' : '' }}">
                        <i class="bi bi-gear"></i>Configuración
                    </a>
                </div>
            </div>
            @endif

            {{-- ── Asistencia GLPI ── --}}
            @can('acceso_asistencia')
            <div class="vti-nav-group" data-group="asistencia">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-headset"></i><span class="sb-text">Asistencia GLPI</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    <a href="{{ route('asistencia.ranking') }}" class="vti-nav-link {{ request()->routeIs('asistencia.ranking') ? 'active' : '' }}">
                        <i class="bi bi-trophy"></i>Ranking técnicos
                    </a>
                    <a href="{{ route('asistencia.asignacion') }}" class="vti-nav-link {{ request()->routeIs('asistencia.asignacion*') ? 'active' : '' }}">
                        <i class="bi bi-person-plus"></i>Asignación
                    </a>
                    <a href="{{ route('asistencia.monitor') }}" class="vti-nav-link {{ request()->routeIs('asistencia.monitor') ? 'active' : '' }}">
                        <i class="bi bi-display"></i>Monitor en vivo
                    </a>
                </div>
            </div>
            @endcan

            {{-- ── Active Directory ── --}}
            @if(auth()->user()->can('acceso_ad') || auth()->user()->can('acceso_ad2') || auth()->user()->can('acceso_ad3') || auth()->user()->can('acceso_ad4') || auth()->user()->can('acceso_ad_consolidado') || auth()->user()->can('acceso_entra'))
            <div class="vti-nav-group" data-group="ad">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-diagram-3-fill"></i><span class="sb-text">AD | EntraID</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    @can('acceso_ad')
                    <a href="{{ route('admin.active_directory.index') }}" class="vti-nav-link {{ request()->routeIs('admin.active_directory.*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-3"></i>AD Verfrut
                    </a>
                    @endcan
                    @can('acceso_ad2')
                    <a href="{{ route('admin.active_directory2.index') }}" class="vti-nav-link {{ request()->routeIs('admin.active_directory2.*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-3"></i>AD Grupo Verfrut (Perú)
                    </a>
                    @endcan
                    @can('acceso_ad3')
                    <a href="{{ route('admin.active_directory3.index') }}" class="vti-nav-link {{ request()->routeIs('admin.active_directory3.*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-3"></i>AD Unifrutti
                    </a>
                    @endcan
                    @can('acceso_ad4')
                    <a href="{{ route('admin.active_directory4.index') }}" class="vti-nav-link {{ request()->routeIs('admin.active_directory4.*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-3"></i>AD Unistgont
                    </a>
                    @endcan
                    @can('acceso_ad_consolidado')
                    <a href="{{ route('admin.ad_consolidado.index') }}" class="vti-nav-link {{ request()->routeIs('admin.ad_consolidado.*') ? 'active' : '' }}">
                        <i class="bi bi-table"></i>Consolidado AD
                    </a>
                    @endcan
                    @can('acceso_entra')
                    <a href="{{ route('admin.entra_id.index') }}" class="vti-nav-link {{ request()->routeIs('admin.entra_id.index') ? 'active' : '' }}">
                        <i class="bi bi-microsoft"></i>Entra ID
                    </a>
                    <a href="{{ route('admin.entra_id.dashboard') }}" class="vti-nav-link {{ request()->routeIs('admin.entra_id.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-heart-pulse"></i>Salud de datos
                    </a>
                    <a href="{{ route('admin.entra_id.inspector') }}" class="vti-nav-link {{ request()->routeIs('admin.entra_id.inspector*') ? 'active' : '' }}">
                        <i class="bi bi-clipboard2-data"></i>Value Inspector
                    </a>
                    <a href="{{ route('admin.buzones.dashboard') }}" class="vti-nav-link {{ request()->routeIs('admin.buzones.*') ? 'active' : '' }}">
                        <i class="bi bi-envelope-exclamation"></i>Actividad de buzones
                    </a>
                    <a href="{{ route('admin.entra_id.mfa.dashboard') }}" class="vti-nav-link {{ request()->routeIs('admin.entra_id.mfa.*') ? 'active' : '' }}">
                        <i class="bi bi-shield-lock"></i>MFA
                    </a>
                    @endcan
                </div>
            </div>
            @endif

            {{-- ── Monitoreo ── --}}
            @if(auth()->user()->can('acceso_monitoreo') || auth()->user()->can('acceso_sitios') || auth()->user()->can('acceso_mapa_geografico'))
            <div class="vti-nav-group" data-group="monitoreo">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-broadcast-pin"></i><span class="sb-text">Monitoreo</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    @can('acceso_monitoreo')
                    <a href="{{ route('admin.monitoreo.mapas.index') }}" class="vti-nav-link {{ request()->routeIs('admin.monitoreo.mapas.*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-2"></i>Mapa de red
                    </a>
                    <a href="{{ route('admin.monitoreo.muro') }}" class="vti-nav-link {{ request()->routeIs('admin.monitoreo.muro*') ? 'active' : '' }}">
                        <i class="bi bi-tv"></i>Muro de monitoreo
                    </a>
                    @endcan
                    @can('acceso_sitios')
                    <a href="{{ route('admin.sitios.index') }}" class="vti-nav-link {{ request()->routeIs('admin.sitios.index') || request()->routeIs('admin.sitios.show') ? 'active' : '' }}">
                        <i class="bi bi-pin-map-fill"></i>Sitios
                    </a>
                    <a href="{{ route('admin.sitios.dashboard') }}" class="vti-nav-link {{ request()->routeIs('admin.sitios.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-graph-up"></i>Avance de enlazamiento
                    </a>
                    <a href="{{ route('admin.sitios.descubrimiento') }}" class="vti-nav-link {{ request()->routeIs('admin.sitios.descubrimiento') ? 'active' : '' }}">
                        <i class="bi bi-search"></i>Descubrir hosts
                    </a>
                    <a href="{{ route('admin.sitios.enlaces') }}" class="vti-nav-link {{ request()->routeIs('admin.sitios.enlaces*') ? 'active' : '' }}">
                        <i class="bi bi-link-45deg"></i>Enlaces con CheckMK
                    </a>
                    <a href="{{ route('admin.sitios.terreno') }}" class="vti-nav-link {{ request()->routeIs('admin.sitios.terreno*') ? 'active' : '' }}">
                        <i class="bi bi-phone"></i>Terreno
                    </a>
                    @endcan
                    @can('acceso_mapa_geografico')
                    <a href="{{ route('admin.mapa-geografico') }}" class="vti-nav-link {{ request()->routeIs('admin.mapa-geografico') ? 'active' : '' }}">
                        <i class="bi bi-geo-alt-fill"></i>Mapa geográfico
                    </a>
                    @endcan
                </div>
            </div>
            @endif

            {{-- ── Informes ── --}}
            @can('acceso_informes')
            <div class="vti-nav-group" data-group="informes">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-table"></i><span class="sb-text">Informes</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    <a href="{{ route('admin.informes.sitios') }}" class="vti-nav-link {{ request()->routeIs('admin.informes.sitios*') ? 'active' : '' }}">
                        <i class="bi bi-pin-map-fill"></i>Sitios
                    </a>
                </div>
            </div>
            @endcan

            {{-- ── KPIs ── --}}
            @can('acceso_kpi')
            <div class="vti-nav-group" data-group="kpi">
                <button type="button" class="vti-nav-group-toggle">
                    <i class="bi bi-graph-up-arrow"></i><span class="sb-text">KPIs</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    <a href="{{ route('admin.kpi.disponibilidad.dashboard') }}" class="vti-nav-link {{ request()->routeIs('admin.kpi.disponibilidad.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-activity"></i>Disponibilidad
                    </a>
                    <a href="{{ route('admin.kpi.disponibilidad.servicios') }}" class="vti-nav-link {{ request()->routeIs('admin.kpi.disponibilidad.servicios') ? 'active' : '' }}">
                        <i class="bi bi-hdd-stack"></i>Servicios críticos
                    </a>
                    <a href="{{ route('admin.kpi.disponibilidad.excepciones') }}" class="vti-nav-link {{ request()->routeIs('admin.kpi.disponibilidad.excepciones') ? 'active' : '' }}">
                        <i class="bi bi-shield-check"></i>Excepciones
                    </a>
                    <a href="{{ route('admin.kpi.disponibilidad.informe') }}" class="vti-nav-link {{ request()->routeIs('admin.kpi.disponibilidad.informe') ? 'active' : '' }}">
                        <i class="bi bi-file-earmark-bar-graph"></i>Informe anual
                    </a>
                </div>
            </div>
            @endcan

            {{-- ── Admin ── --}}
            @can('admin')
            <div class="vti-nav-divider"></div>
            <div class="vti-nav-group" data-group="admin">
                <button type="button" class="vti-nav-group-toggle" style="color:#fca5a5">
                    <i class="bi bi-shield-lock-fill"></i><span class="sb-text">Admin</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="vti-nav-group-items">
                    <a href="{{ route('admin.usuarios.index') }}" class="vti-nav-link {{ request()->routeIs('admin.usuarios.*') ? 'active' : '' }}">
                        <i class="bi bi-people-fill"></i>Usuarios
                    </a>
                    <a href="{{ route('admin.configuracion.index') }}" class="vti-nav-link {{ request()->routeIs('admin.configuracion.*') ? 'active' : '' }}">
                        <i class="bi bi-gear-fill"></i>Configuración
                    </a>
                </div>
            </div>
            @endcan

        </nav>
    </aside>

    {{-- ════════════════════════════ TOPBAR ════════════════════════════ --}}
    @php
        // ── Breadcrumb dinámico según ruta actual ──────────────────────
        $rn = Route::currentRouteName() ?? '';

        // [prefijo de ruta => [Grupo, Página]]
        $mapaBread = [
            'facturas.pendientes'         => ['Facturación', 'Facturas Pendientes'],
            'facturas.resumen_servicios'  => ['Facturación', 'Resumen por Servicio'],
            'facturas.resumen'            => ['Facturación', 'Resumen por Cuenta Contable'],
            'facturas'                    => ['Facturación', 'Facturas'],
            'entregas_facturas'           => ['Facturación', 'Entregas de Facturas'],
            'servicios'                   => ['Facturación', 'Servicios'],
            'familias'                    => ['Facturación', 'Familias'],
            'empresas'                    => ['Facturación', 'Empresas'],
            'companias'                   => ['Facturación', 'Compañías'],
            'cuentas_contables'           => ['Facturación', 'Cuentas Contables'],
            'lineas_telefonicas'          => ['Telefonía', 'Líneas Telefónicas'],
            'emisores'                    => ['Telefonía', 'Emisores'],
            'usuarios_telefonicos'        => ['Telefonía', 'Usuarios'],
            'ubicaciones'                 => ['Telefonía', 'Ubicaciones'],
            'marcas'                      => ['Telefonía', 'Marcas'],
            'aparatos'                    => ['Telefonía', 'Aparatos'],
            'centros_costo'               => ['Telefonía', 'Centros de Costo'],
            'importaciones_movistar'      => ['Telefonía', 'Importaciones Movistar'],
            'importaciones_entel'         => ['Telefonía', 'Importaciones Entel'],
            'importaciones_wom.plantilla' => ['Telefonía', 'Plantilla WOM'],
            'importaciones_wom'           => ['Telefonía', 'Importaciones WOM'],
            'informes.telefonia'          => ['Telefonía', 'Informe Telefonía'],
            'roamings'                    => ['Telefonía', 'Roamings'],
            'equipos'                     => ['Telefonía', 'Equipos'],
            'actas_entrega_telefono'      => ['Telefonía', 'Actas de Entrega'],
            'actas_devolucion_telefono'   => ['Telefonía', 'Actas de Devolución'],
            // El módulo es uno solo; el dominio se ve dentro de la pantalla.
            // Estas claves matchean por prefijo, así que cubren los dos
            // dominios y el selector (inventario.verfrut.equipos,
            // inventario.unifrutti.equipos, inventario.elegir.equipos…).
            'inventario.verfrut.dashboard'   => ['Inventario TI', 'Dashboard'],
            'inventario.unifrutti.dashboard' => ['Inventario TI', 'Dashboard'],
            'inventario.elegir.dashboard'    => ['Inventario TI', 'Dashboard'],
            'inventario.verfrut.equipos'     => ['Inventario TI', 'Equipos'],
            'inventario.unifrutti.equipos'   => ['Inventario TI', 'Equipos'],
            'inventario.elegir.equipos'      => ['Inventario TI', 'Equipos'],
            'inventario.verfrut.cruce'       => ['Inventario TI', 'Cruce AD ↔ GLPI'],
            'inventario.unifrutti.cruce'     => ['Inventario TI', 'Cruce AD ↔ GLPI'],
            'inventario.elegir.cruce'        => ['Inventario TI', 'Cruce AD ↔ GLPI'],
            'inventario.verfrut.actas'       => ['Inventario TI', 'Actas de Entrega'],
            'inventario.unifrutti.actas'     => ['Inventario TI', 'Actas de Entrega'],
            'inventario.elegir.actas'        => ['Inventario TI', 'Actas de Entrega'],
            'licencias'                      => ['Inventario TI', 'Licencias'],
            'admin.active_directory3'     => ['AD | EntraID', 'AD Unifrutti'],
            'admin.active_directory4'     => ['AD | EntraID', 'AD Unistgont'],
            'admin.ad_consolidado'        => ['AD | EntraID', 'Consolidado AD'],
            'admin.active_directory2'     => ['Active Directory', 'AD Grupo Verfrut (Perú)'],
            'admin.active_directory'      => ['Active Directory', 'AD Verfrut'],
            'admin.entra_id.mfa'          => ['AD | EntraID', 'MFA'],
            'admin.buzones'               => ['AD | EntraID', 'Actividad de buzones'],
            'admin.entra_id.dashboard'    => ['AD | EntraID', 'Salud de datos'],
            'admin.entra_id.inspector'    => ['AD | EntraID', 'Value Inspector'],
            'admin.entra_id'              => ['AD | EntraID', 'Entra ID'],
            'admin.monitoreo.mapas'       => ['Monitoreo', 'Mapa de red'],
            'admin.sitios.dashboard'      => ['Monitoreo', 'Avance de enlazamiento'],
            'admin.sitios.descubrimiento' => ['Monitoreo', 'Descubrir hosts'],
            'admin.sitios.enlaces'        => ['Monitoreo', 'Enlaces con CheckMK'],
            'admin.sitios.terreno'        => ['Monitoreo', 'Levantamiento en terreno'],
            'admin.sitios.importar'       => ['Monitoreo', 'Importar sitios'],
            'admin.sitios'                => ['Monitoreo', 'Sitios'],
            'admin.usuarios'              => ['Admin', 'Usuarios'],
            'admin.configuracion'         => ['Admin', 'Configuración'],
            'home'                        => [null, 'Inicio'],
        ];

        $breadGrupo  = null;
        $breadPagina = null;
        foreach ($mapaBread as $prefijo => [$g, $p]) {
            if ($rn === $prefijo || str_starts_with($rn, $prefijo . '.')) {
                $breadGrupo  = $g;
                $breadPagina = $p;
                break;
            }
        }

        // Sufijo de acción
        $breadAccion = null;
        if (str_ends_with($rn, '.create'))                 $breadAccion = 'Crear';
        elseif (str_ends_with($rn, '.edit'))               $breadAccion = 'Editar';
        elseif (str_ends_with($rn, '.show'))               $breadAccion = 'Detalle';
        elseif (str_ends_with($rn, '.importar_correos') || str_ends_with($rn, '.procesar_importacion')) $breadAccion = 'Importar correos';

        // URL del índice del módulo (para enlazar la página cuando hay acción)
        $breadPaginaUrl = null;
        if ($breadAccion) {
            $indexRoute = \Illuminate\Support\Str::beforeLast($rn, '.') . '.index';
            if (Route::has($indexRoute)) {
                try { $breadPaginaUrl = route($indexRoute); } catch (\Throwable) {}
            }
        }
    @endphp

    <header class="vti-topbar">
        <button type="button" class="vti-burger" id="sidebarToggle" aria-label="Abrir menú">
            <i class="bi bi-list"></i>
        </button>

        <nav class="vti-breadcrumb" aria-label="breadcrumb">
            <a href="{{ url('/home') }}"><i class="bi bi-house-door"></i>Inicio</a>
            @if($breadGrupo)
                <span class="sep crumb-mid"><i class="bi bi-chevron-right"></i></span>
                <span class="crumb-mid">{{ $breadGrupo }}</span>
            @endif
            @if($breadPagina && $breadPagina !== 'Inicio')
                <span class="sep"><i class="bi bi-chevron-right"></i></span>
                @if($breadAccion)
                    @if($breadPaginaUrl)
                        <a href="{{ $breadPaginaUrl }}">{{ $breadPagina }}</a>
                    @else
                        <span>{{ $breadPagina }}</span>
                    @endif
                    <span class="sep"><i class="bi bi-chevron-right"></i></span>
                    <span class="current">{{ $breadAccion }}</span>
                @else
                    <span class="current">{{ $breadPagina }}</span>
                @endif
            @endif
        </nav>

        {{-- ── Reloj ────────────────────────────────────────────────────────
             Se pinta ya con la hora del SERVIDOR, no con `new Date()`: un
             equipo con el reloj desajustado mostraría una hora distinta a la
             que el sistema realmente registra, que es justo lo contrario de
             para lo que está esto. El JavaScript solo lo hace avanzar. --}}
        @php
            $zonaReloj  = \App\Support\ZonaHoraria::actual();
            $ahoraReloj = now()->setTimezone($zonaReloj);
        @endphp
        <div class="vti-reloj" id="vtiReloj"
             data-zona="{{ $zonaReloj }}"
             data-servidor="{{ now()->valueOf() }}"
             title="Hora de {{ \App\Support\ZonaHoraria::OPCIONES[$zonaReloj] ?? $zonaReloj }}">
            <span class="fecha" id="vtiRelojFecha">{{ $ahoraReloj->locale('es')->isoFormat('ddd D MMM') }}</span>
            <span class="hora"  id="vtiRelojHora">{{ $ahoraReloj->format('H:i:s') }}</span>
            <span class="zona">{{ $ahoraReloj->format('T') }}</span>
        </div>

        {{-- Lado derecho: buscador, campana y usuario. Va agrupado para que la
             barra tenga tres columnas (migas · reloj · esto) y nada se pise. --}}
        <div class="vti-topbar-der">
        {{-- Buscador: abre la paleta de comandos (partials/_paleta_comandos) --}}
        <button type="button" class="vti-buscar" id="vtiBuscarBtn" title="Buscar (Ctrl+K)">
            <i class="bi bi-search"></i><span>Buscar…</span><kbd class="cp-kbd">Ctrl K</kbd>
        </button>

        {{-- Campana de notificaciones (partials/_campana) --}}
        @include('partials._campana')

        {{-- Usuario --}}
        <div class="vti-user-menu" id="userMenu">
            @php
                $userIniciales = collect(explode(' ', Auth::user()->name))->take(2)->map(fn($p) => strtoupper(substr($p,0,1)))->join('');
            @endphp
            <button type="button" class="vti-user-btn" id="userMenuBtn">
                <span class="vti-user-avatar">{{ $userIniciales }}</span>
                <span class="vti-user-name">{{ Auth::user()->name }}</span>
                <i class="bi bi-chevron-down" style="font-size:.65rem;color:#94a3b8"></i>
            </button>
            <div class="vti-user-dropdown" id="userDropdown">
                @can('admin')
                <a href="{{ route('admin.usuarios.index') }}">
                    <i class="bi bi-people-fill"></i>{{ __('Gestión de Usuarios') }}
                </a>
                <hr>
                @endcan
                {{-- Preferencias de este navegador: tema y densidad (ver el script del <head>) --}}
                <div class="vti-pref">
                    <small>Tema</small>
                    <div class="seg" data-pref="tema" role="group" aria-label="Tema">
                        <button type="button" data-v="claro"><i class="bi bi-sun"></i>Claro</button>
                        <button type="button" data-v="oscuro"><i class="bi bi-moon-stars"></i>Oscuro</button>
                        <button type="button" data-v="sistema"><i class="bi bi-circle-half"></i>Sistema</button>
                    </div>
                </div>
                <div class="vti-pref">
                    <small>Densidad</small>
                    <div class="seg" data-pref="densidad" role="group" aria-label="Densidad">
                        <button type="button" data-v="normal"><i class="bi bi-distribute-vertical"></i>Normal</button>
                        <button type="button" data-v="compacta"><i class="bi bi-list"></i>Compacta</button>
                    </div>
                </div>
                <hr>
                <a href="{{ route('logout') }}"
                   onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                    <i class="bi bi-box-arrow-right"></i>{{ __('Cerrar Sesión') }}
                </a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                    @csrf
                </form>
            </div>
        </div>
        </div>{{-- /vti-topbar-der --}}
    </header>
    @endauth

    {{-- ════════════════════════════ CONTENIDO ════════════════════════════ --}}
    <div id="app" class="@auth vti-main @endauth">
        <main class="@auth vti-main-inner @else py-4 @endauth">
            <div class="@guest container @endguest">
                {{-- Mensajes de la sesión y errores de validación: como avisos flotantes
                     (window.vtiAviso, al inicio del body), sin desplazar el contenido. --}}
                @php
                    $avisosSesion = [];
                    if (session('success')) $avisosSesion[] = ['texto' => (string) session('success'), 'tipo' => 'exito'];
                    if (session('error'))   $avisosSesion[] = ['texto' => (string) session('error'),   'tipo' => 'error'];
                    if ($errors->any())     $avisosSesion[] = ['texto' => '', 'tipo' => 'error',
                                                               'titulo' => 'Corrige los siguientes campos:', 'lista' => $errors->all()];
                @endphp
                @if ($avisosSesion)
                    <script>
                        (@json($avisosSesion)).forEach(a => vtiAviso(a.texto, a.tipo, { titulo: a.titulo, lista: a.lista }));
                    </script>
                @endif
            </div>

            @yield('content')
        </main>

        <script>
            // ── Sidebar: toggle móvil + grupos colapsables ──────────────────
            (function () {
                const sidebar  = document.getElementById('vtiSidebar');
                const backdrop = document.getElementById('sidebarBackdrop');
                const toggle   = document.getElementById('sidebarToggle');
                if (!sidebar) return;

                // Toggle móvil
                function openSidebar()  { sidebar.classList.add('show');    backdrop.classList.add('show'); }
                function closeSidebar() { sidebar.classList.remove('show'); backdrop.classList.remove('show'); }

                toggle?.addEventListener('click', openSidebar);
                backdrop?.addEventListener('click', closeSidebar);

                // Fijo / minimizado (desktop). Minimizado, se despliega encima de
                // la aplicación al pasar el mouse y vuelve a su lugar al salir.
                const html        = document.documentElement;
                const collapseBtn = document.getElementById('sidebarCollapseBtn');
                const minimizado  = () => html.classList.contains('sb-collapsed') && window.innerWidth >= 992;
                let tAbrir = null, tCerrar = null;
                function rotular() {
                    const t = html.classList.contains('sb-collapsed') ? 'Dejar el menú fijo' : 'Minimizar menú';
                    collapseBtn?.setAttribute('title', t);
                    collapseBtn?.setAttribute('aria-label', t);
                }
                function desplegar(espera) {
                    clearTimeout(tCerrar);
                    if (!minimizado() || sidebar.classList.contains('sb-flota')) return;
                    clearTimeout(tAbrir);
                    tAbrir = setTimeout(() => sidebar.classList.add('sb-flota'), espera);
                }
                function plegar(espera) {
                    clearTimeout(tAbrir);
                    clearTimeout(tCerrar);
                    tCerrar = setTimeout(() => sidebar.classList.remove('sb-flota'), espera);
                }
                sidebar.addEventListener('mouseenter', () => desplegar(120));
                sidebar.addEventListener('mouseleave', () => plegar(280));
                sidebar.addEventListener('focusin',    () => desplegar(0));
                sidebar.addEventListener('focusout',   e => { if (!sidebar.contains(e.relatedTarget)) plegar(0); });
                collapseBtn?.addEventListener('click', () => {
                    const contraido = html.classList.toggle('sb-collapsed');
                    // Al minimizar se cierra aunque el mouse siga encima; al fijar ya no flota.
                    clearTimeout(tAbrir); clearTimeout(tCerrar);
                    sidebar.classList.remove('sb-flota');
                    if (contraido) collapseBtn.blur();
                    rotular();
                    try { localStorage.setItem('vti_sb_collapsed', contraido ? '1' : '0'); } catch (e) {}
                });
                rotular();

                // Cerrar al navegar (móvil)
                sidebar.querySelectorAll('a.vti-nav-link').forEach(link => {
                    link.addEventListener('click', () => {
                        if (window.innerWidth < 992) closeSidebar();
                    });
                });

                // Grupos colapsables — modo acordeón (solo uno abierto a la vez)
                const KEY    = 'vti_sidebar_open_group';
                const grupos = sidebar.querySelectorAll('.vti-nav-group');
                let abierto  = null;
                try { abierto = localStorage.getItem(KEY); } catch (e) {}

                // Prioridad: grupo con link activo > último abierto por el usuario
                let grupoInicial = null;
                grupos.forEach(g => {
                    if (g.querySelector('.vti-nav-link.active')) grupoInicial = g.dataset.group;
                });
                if (!grupoInicial) grupoInicial = abierto;

                grupos.forEach(grupo => {
                    const id        = grupo.dataset.group;
                    const toggleBtn = grupo.querySelector('.vti-nav-group-toggle');

                    if (id === grupoInicial) grupo.classList.add('open');

                    toggleBtn.addEventListener('click', () => {
                        const estabaAbierto = grupo.classList.contains('open');
                        // Cerrar todos
                        grupos.forEach(g => g.classList.remove('open'));
                        // Abrir el clickeado (si estaba cerrado)
                        if (!estabaAbierto) grupo.classList.add('open');
                        try {
                            if (estabaAbierto) localStorage.removeItem(KEY);
                            else               localStorage.setItem(KEY, id);
                        } catch (e) {}
                    });
                });
            })();

            // ── Dropdown usuario ────────────────────────────────────────────
            (function () {
                const btn  = document.getElementById('userMenuBtn');
                const menu = document.getElementById('userDropdown');
                if (!btn || !menu) return;

                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    menu.classList.toggle('show');
                });
                document.addEventListener('click', (e) => {
                    if (!menu.contains(e.target)) menu.classList.remove('show');
                });

                // Selectores de tema y densidad: marcan la opción vigente y la
                // cambian al vuelo (también si se cambia desde la paleta o desde
                // otra pestaña, por los eventos vti:tema / vti:densidad).
                const actual = {
                    tema:     () => document.documentElement.dataset.vtiTema || 'claro',
                    densidad: () => document.documentElement.classList.contains('vti-compacto') ? 'compacta' : 'normal',
                };
                const marcar = () => menu.querySelectorAll('.vti-pref .seg').forEach(seg => {
                    const v = actual[seg.dataset.pref]();
                    seg.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b.dataset.v === v));
                });
                menu.querySelectorAll('.vti-pref .seg button').forEach(b => b.addEventListener('click', () => {
                    const pref = b.closest('.seg').dataset.pref;
                    (pref === 'tema' ? window.vtiTema : window.vtiDensidad)(b.dataset.v);
                }));
                document.addEventListener('vti:tema', marcar);
                document.addEventListener('vti:densidad', marcar);
                marcar();
            })();

                /* ── Reloj del topbar ──────────────────────────────────────
                   Avanza desde la hora que mandó el SERVIDOR, no desde la del
                   equipo. Así un PC con el reloj corrido no muestra una hora
                   distinta a la que el sistema registra —que es el problema
                   que todo esto vino a arreglar—. Del reloj local solo se usa
                   cuánto ha pasado desde que cargó la página, que en unos
                   minutos no se desvía de forma apreciable. */
                (function () {
                    const caja = document.getElementById('vtiReloj');
                    if (!caja) return;

                    const zona     = caja.dataset.zona;
                    const servidor = Number(caja.dataset.servidor);
                    if (!servidor) return;

                    const partida = Date.now();
                    const elHora  = document.getElementById('vtiRelojHora');
                    const elFecha = document.getElementById('vtiRelojFecha');

                    let fHora, fFecha;
                    try {
                        fHora  = new Intl.DateTimeFormat('es-CL', {
                            timeZone: zona, hour: '2-digit', minute: '2-digit',
                            second: '2-digit', hour12: false,
                        });
                        fFecha = new Intl.DateTimeFormat('es-CL', {
                            timeZone: zona, weekday: 'short', day: '2-digit', month: 'short',
                        });
                    } catch {
                        // Navegador sin esa zona: se queda con lo que pintó el
                        // servidor, que es correcto aunque no avance.
                        return;
                    }

                    const pintar = () => {
                        const ahora = new Date(servidor + (Date.now() - partida));
                        elHora.textContent = fHora.format(ahora);
                        if (elFecha) {
                            elFecha.textContent = fFecha.format(ahora).replace(/\.$/, '');
                        }
                    };

                    pintar();
                    let tic = setInterval(pintar, 1000);

                    // Con la pestaña oculta el navegador frena los temporizadores;
                    // al volver hay que repintar de inmediato para no mostrar una
                    // hora vieja durante un segundo.
                    document.addEventListener('visibilitychange', () => {
                        if (document.hidden) {
                            clearInterval(tic);
                        } else {
                            pintar();
                            tic = setInterval(pintar, 1000);
                        }
                    });
                })();

            // ── Auto-dismiss alertas ────────────────────────────────────────
            setTimeout(() => {
                document.querySelectorAll('.alert:not(.no-autodismiss)').forEach(el => {
                    el.style.transition = 'opacity 0.5s ease';
                    el.style.opacity = '0';
                    setTimeout(() => el.remove(), 500);
                });
            }, 3000);

            // ── Modal de confirmación de eliminación ────────────────────────
            (function () {
                let pendingForm = null;
                let modal       = null;

                const modalEl   = document.getElementById('modalConfirmarEliminar');
                const btnOk     = document.getElementById('modal-confirm-btn');
                const lblNom    = document.getElementById('modal-confirm-nombre');
                const lblVerb   = document.getElementById('modal-confirm-verb');
                const lblTitle  = document.getElementById('modal-confirm-title');
                const lblSub    = document.getElementById('modal-confirm-subtitle');
                const btnIcon   = document.getElementById('modal-confirm-btn-icon');
                const btnText   = document.getElementById('modal-confirm-btn-text');
                const hdr       = document.getElementById('modal-confirm-header');
                const iconWrap  = document.getElementById('modal-confirm-icon-wrap');
                const iconEl    = document.getElementById('modal-confirm-icon');
                if (!modalEl || !btnOk || !lblNom) return;

                function getModal() {
                    if (!modal) {
                        try { modal = new bootstrap.Modal(modalEl); }
                        catch (e) { return null; }
                    }
                    return modal;
                }

                document.addEventListener('submit', function (e) {
                    const form = e.target;
                    if (!form.hasAttribute('data-confirm')) return;
                    const m = getModal();
                    if (!m) return;
                    e.preventDefault();
                    pendingForm = form;

                    lblNom.textContent = form.dataset.confirm || 'este registro';

                    const verb    = form.dataset.confirmVerb    || 'eliminar';
                    const title   = form.dataset.confirmTitle   || 'Confirmar eliminación';
                    const sub     = form.dataset.confirmSub     || 'Esta acción no se puede deshacer';
                    const btnLbl  = form.dataset.confirmBtn     || ('Sí, ' + verb);
                    const icon    = form.dataset.confirmIcon    || 'bi-trash3-fill';
                    const color   = form.dataset.confirmColor   || 'danger';

                    if (lblVerb)  lblVerb.textContent  = verb;
                    if (lblTitle) lblTitle.textContent = title;
                    if (lblSub)   lblSub.textContent   = sub;
                    if (btnText)  btnText.textContent  = btnLbl;
                    if (btnIcon)  { btnIcon.className = ''; btnIcon.classList.add('bi', icon, 'me-1'); }

                    const colors = { danger: ['#fff1f2','#fee2e2','#dc2626'], warning: ['#fffbeb','#fef3c7','#d97706'], success: ['#f0fdf4','#dcfce7','#16a34a'] };
                    const [bgHdr, bgIcon, clrIcon] = colors[color] || colors.danger;
                    if (hdr)      hdr.style.background      = bgHdr;
                    if (iconWrap) iconWrap.style.background = bgIcon;
                    if (iconEl)   iconEl.style.color        = clrIcon;
                    btnOk.className = `btn btn-${color} btn-sm px-4`;

                    m.show();
                });

                btnOk.addEventListener('click', function () {
                    const m = getModal();
                    if (m) m.hide();
                    if (pendingForm) {
                        pendingForm.removeAttribute('data-confirm');
                        pendingForm.submit();
                        pendingForm = null;
                    }
                });

                modalEl.addEventListener('hidden.bs.modal', function () {
                    pendingForm = null;
                });
            })();

            // ── Carga entre páginas: barra arriba y, si demora, píldora abajo ─
            (function () {
                const loader = document.getElementById('page-loader');
                const bar    = document.getElementById('page-bar');

                const SKIP_SAME_PAGE = true;

                let barTimer = null;
                let guardia  = null;
                let pildora  = null;

                function startLoader() {
                    // La píldora solo si tarda: una navegación rápida no muestra nada más que la barra.
                    clearTimeout(pildora);
                    pildora = setTimeout(() => loader.classList.add('active'), 1000);
                    document.documentElement.classList.add('vti-cargando');
                    bar.style.width = '0%';
                    let pct = 0;
                    clearInterval(barTimer);
                    barTimer = setInterval(() => {
                        pct += pct < 30 ? 8 : pct < 60 ? 4 : pct < 85 ? 1.5 : 0.3;
                        if (pct > 92) pct = 92;
                        bar.style.width = pct + '%';
                    }, 120);

                    // Red de seguridad: este velo solo se apaga cuando carga otra
                    // página. Si el clic terminó en una descarga, en un archivo
                    // que el navegador abre aparte o en una navegación cancelada,
                    // ese momento no llega nunca y la pantalla queda tapada. Antes
                    // que dejarla inutilizable, se destapa sola.
                    clearTimeout(guardia);
                    guardia = setTimeout(stopLoader, 20000);
                }

                function stopLoader() {
                    clearTimeout(guardia);
                    clearTimeout(pildora);
                    clearInterval(barTimer);
                    document.documentElement.classList.remove('vti-cargando');
                    // Botones desactivados por un envío que terminó en descarga o se canceló.
                    document.querySelectorAll('[data-vti-enviando]').forEach(b => { b.disabled = false; b.removeAttribute('data-vti-enviando'); });
                    bar.style.width = '100%';
                    setTimeout(() => {
                        loader.classList.remove('active');
                        bar.style.transition = 'none';
                        bar.style.width = '0%';
                        setTimeout(() => { bar.style.transition = 'width 0.3s ease'; }, 50);
                    }, 300);
                }

                function shouldSkip(anchor) {
                    const attr = anchor.getAttribute('href') || '';
                    const full = anchor.href || '';
                    if (!attr || attr.startsWith('#') || attr.startsWith('javascript') || attr.startsWith('mailto')) return true;
                    if (anchor.dataset.bsToggle || anchor.dataset.bsDismiss) return true;
                    if (SKIP_SAME_PAGE && full === window.location.href) return true;

                    // Descargas: el archivo baja pero la página NO se recarga, así
                    // que nunca llega el `load` que apaga el velo y se queda
                    // «Cargando…» para siempre. Vale para el atributo `download`,
                    // para lo marcado a mano y para las rutas que devuelven archivo.
                    if (anchor.hasAttribute('download')) return true;
                    if (anchor.dataset.noLoader !== undefined) return true;
                    if (/\/(excel|pdf|plantilla|descargar|exportar)(\/|\?|$)/i.test(full)) return true;
                    if (/\.(xlsx?|pdf|csv|zip|docx?)(\?|$)/i.test(full)) return true;

                    return false;
                }

                document.addEventListener('click', function (e) {
                    // Si otro script ya se hizo cargo del clic no va a haber
                    // navegación, así que tampoco debe haber velo.
                    if (e.defaultPrevented) return;

                    const anchor = e.target.closest('a[href]');
                    if (!anchor) return;
                    if (anchor.target === '_blank') return;
                    if (e.ctrlKey || e.metaKey || e.shiftKey) return;
                    if (shouldSkip(anchor)) return;

                    startLoader();
                });

                // Envíos: barra de carga y el botón desactivado, para que no se
                // envíe dos veces. Se mira en el siguiente tick si otro script
                // canceló el envío (validaciones propias, confirmaciones).
                document.addEventListener('submit', function (e) {
                    const form = e.target, boton = e.submitter;
                    if (form.target === '_blank' || form.dataset.noLoader !== undefined) return;
                    if (/\/(excel|pdf|plantilla|descargar|exportar|export)(\/|\?|$)/i.test(form.action || '')) return;
                    setTimeout(() => {
                        if (e.defaultPrevented) return;
                        startLoader();
                        // Después de enviar: desactivarlo antes quitaría su name/value del envío.
                        if (boton && !boton.disabled) { boton.disabled = true; boton.setAttribute('data-vti-enviando', ''); }
                    }, 0);
                });

                document.addEventListener('change', function (e) {
                    const input = e.target;
                    if (input.type !== 'radio' && input.type !== 'checkbox') return;
                    if (!input.form) return;
                    if (input.form.dataset.noLoader !== undefined) return;
                    if (input.form.dataset.vtiVivo !== undefined) return;   // tabla viva: no navega
                    if (input.dataset.noLoader !== undefined) return;
                    const onchange = input.getAttribute('onchange') || '';
                    if (!onchange.includes('submit')) return;
                    startLoader();
                });

                window.addEventListener('pageshow', function (e) {
                    stopLoader();
                });

                if (document.readyState === 'complete') {
                    stopLoader();
                } else {
                    window.addEventListener('load', stopLoader);
                }
            })();
        </script>
    </div>
    @auth
    {{-- Panel lateral de detalle (estilos «Panel lateral de detalle», arriba) --}}
    <div class="vpn-fondo" id="vpnFondo"></div>
    <aside class="vpn" id="vpn" role="dialog" aria-modal="true" aria-labelledby="vpnTitulo" aria-hidden="true">
        <div class="vpn-cab">
            <div class="vpn-titulo" id="vpnTitulo">Detalle</div>
            <button type="button" class="vpn-btn" id="vpnAnt" title="Anterior (↑)"><i class="bi bi-chevron-up"></i></button>
            <span class="vpn-pos" id="vpnPos"></span>
            <button type="button" class="vpn-btn" id="vpnSig" title="Siguiente (↓)"><i class="bi bi-chevron-down"></i></button>
            <a class="vpn-btn" id="vpnCompleta" href="#" title="Abrir página completa"><i class="bi bi-box-arrow-up-right"></i></a>
            <button type="button" class="vpn-btn" id="vpnCerrar" title="Cerrar (Esc)"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="vpn-cuerpo" id="vpnCuerpo"></div>
    </aside>
    <script>
        /* ── Panel lateral ─────────────────────────────────────────────────
           Un enlace con data-vti-panel abre su página en el panel de la
           derecha: se pide la página entera y se toma solo el contenido de
           <main>. Lo que necesita los scripts de esa página (modales, botones
           con id propio) no viaja: para eso está «Abrir página completa».
           Ctrl/clic central siguen abriendo en otra pestaña, como siempre. */
        (() => {
            const panel = document.getElementById('vpn'), fondo = document.getElementById('vpnFondo');
            const cuerpo = document.getElementById('vpnCuerpo'), titulo = document.getElementById('vpnTitulo');
            const completa = document.getElementById('vpnCompleta'), pos = document.getElementById('vpnPos');
            const btnAnt = document.getElementById('vpnAnt'), btnSig = document.getElementById('vpnSig');
            let enlaces = [], actual = -1, pedido = null, foco = null;

            const esqueleto = '<div class="vpn-esqueleto"><i style="width:45%"></i><i class="alto"></i><i style="width:80%"></i><i style="width:65%"></i><i style="width:72%"></i><i class="alto"></i><i style="width:50%"></i></div>';

            // Los enlaces hermanos (mismo listado) para moverse con ↑/↓ sin cerrar.
            function hermanos(a) {
                // Solo los del mismo tipo de detalle: en un listado de equipos, el
                // enlace a la línea de cada fila no entra en la secuencia.
                const zona = a.closest('[data-vti-panel-grupo], table') || document;
                const ruta = u => new URL(u, location.href).pathname.replace(/\/[^/]+$/, '');
                const vistos = new Set();
                return [...zona.querySelectorAll('a[data-vti-panel]')]
                    .filter(x => ruta(x.href) === ruta(a.href) && !vistos.has(x.href) && vistos.add(x.href));
            }

            function marcarFila() {
                document.querySelectorAll('tr.vpn-actual').forEach(tr => tr.classList.remove('vpn-actual'));
                const tr = enlaces[actual]?.closest('tr');
                if (tr) { tr.classList.add('vpn-actual'); tr.scrollIntoView({ block: 'nearest' }); }
                btnAnt.disabled = actual <= 0;
                btnSig.disabled = actual < 0 || actual >= enlaces.length - 1;
                pos.textContent = enlaces.length > 1 ? `${actual + 1} / ${enlaces.length}` : '';
            }

            async function cargar(url) {
                if (pedido) pedido.abort();
                pedido = new AbortController();
                completa.href = url;
                cuerpo.innerHTML = esqueleto;
                cuerpo.scrollTop = 0;
                try {
                    const r = await fetch(url, { headers: { Accept: 'text/html', 'X-VTI-Panel': '1' }, signal: pedido.signal, credentials: 'same-origin' });
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
                    const main = doc.querySelector('main.vti-main-inner');
                    if (!main) throw new Error('sin contenido');   // la sesión venció y llegó el login
                    const pagina = main.querySelector('.vti-page') || main;
                    pagina.querySelectorAll('script, .modal, .modal-backdrop').forEach(n => n.remove());
                    // Botones atados por id a scripts de esa página y «Volver»: aquí no sirven.
                    pagina.querySelectorAll('.vti-page-header button[id]').forEach(n => n.remove());
                    pagina.querySelectorAll('.vti-page-header a').forEach(n => { if (/^\s*volver\s*$/i.test(n.textContent)) n.remove(); });
                    // «Generar acta» usa el modal del listado: solo si esta página lo tiene.
                    if (!document.getElementById('modalGenerarActa')) pagina.querySelectorAll('.btn-acta-preset').forEach(n => n.remove());
                    const h = pagina.querySelector('.vti-page-header h4, h1, h2, h4')?.cloneNode(true);
                    h?.querySelectorAll('.badge').forEach(b => b.remove());
                    titulo.textContent = (h?.textContent || doc.title || 'Detalle').trim().replace(/\s+/g, ' ');
                    // Estilos propios de esa vista (@push('styles')) que esta página no tenga.
                    const propios = new Set([...document.querySelectorAll('head style')].map(s => s.textContent));
                    doc.querySelectorAll('head style').forEach(s => { if (!propios.has(s.textContent)) { const c = document.createElement('style'); c.dataset.vpn = ''; c.textContent = s.textContent; document.head.appendChild(c); } });
                    cuerpo.replaceChildren(...pagina.childNodes);
                    document.dispatchEvent(new CustomEvent('vti:contenido', { detail: cuerpo }));
                } catch (e) {
                    if (e.name === 'AbortError') return;
                    titulo.textContent = 'Detalle';
                    cuerpo.innerHTML = `<div class="vpn-error"><i class="bi bi-exclamation-triangle"></i>No se pudo cargar el detalle.<br>
                        <a href="${completa.href.replace(/"/g, '&quot;')}" class="btn btn-sm btn-outline-primary mt-3">Abrir la página completa</a></div>`;
                }
            }

            function abrirEn(i) {
                if (i < 0 || i >= enlaces.length) return;
                actual = i;
                marcarFila();
                cargar(enlaces[i].href);
            }

            function abrir(a) {
                enlaces = hermanos(a);
                const i = enlaces.findIndex(x => x.href === a.href);
                if (i < 0) enlaces = [a];
                if (!panel.classList.contains('abierto')) {
                    foco = document.activeElement;
                    panel.classList.add('abierto'); fondo.classList.add('abierto');
                    panel.setAttribute('aria-hidden', 'false');
                    document.body.style.overflow = 'hidden';
                }
                abrirEn(Math.max(0, i));
                setTimeout(() => document.getElementById('vpnCerrar').focus(), 50);
            }

            function cerrar() {
                if (!panel.classList.contains('abierto')) return;
                if (pedido) pedido.abort();
                panel.classList.remove('abierto'); fondo.classList.remove('abierto');
                panel.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                document.querySelectorAll('tr.vpn-actual').forEach(tr => tr.classList.remove('vpn-actual'));
                document.querySelectorAll('head style[data-vpn]').forEach(s => s.remove());
                foco?.focus?.();
            }

            // En captura: así el clic llega marcado como atendido al script del
            // loader, que no enciende la barra por una navegación que no ocurre.
            document.addEventListener('click', e => {
                const a = e.target.closest('a[data-vti-panel]');
                if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
                if (window.matchMedia('(max-width: 575.98px)').matches) return;   // en teléfono, página completa
                e.preventDefault();
                abrir(a);
            }, true);

            fondo.addEventListener('click', cerrar);
            document.getElementById('vpnCerrar').addEventListener('click', cerrar);
            btnAnt.addEventListener('click', () => abrirEn(actual - 1));
            btnSig.addEventListener('click', () => abrirEn(actual + 1));
            document.addEventListener('keydown', e => {
                if (!panel.classList.contains('abierto')) return;
                if (document.getElementById('cpFondo')?.classList.contains('abierta')) return;   // la paleta manda
                const escribiendo = e.target.closest?.('input, textarea, select, [contenteditable="true"]');
                if (e.key === 'Escape') { e.preventDefault(); cerrar(); }
                else if (!escribiendo && (e.key === 'ArrowDown' || e.key === 'j')) { e.preventDefault(); abrirEn(actual + 1); }
                else if (!escribiendo && (e.key === 'ArrowUp' || e.key === 'k')) { e.preventDefault(); abrirEn(actual - 1); }
            });
        })();
    </script>
    <script>
        /* ── Tablas vivas ──────────────────────────────────────────────────
           Un formulario GET con data-vti-vivo filtra sin recargar: se pide la
           misma página con los filtros nuevos y se reemplaza solo la zona del
           listado (el [data-vti-vivo-zona] que lo contiene, o su .vti-page).
           La búsqueda corre al escribir; radios con onchange="this.form.submit()",
           paginación, orden y «Limpiar» también van por aquí. La URL se
           actualiza, así que recargar, compartir o volver atrás sigue sirviendo.
           Si algo falla, se navega normal: nunca queda peor que antes. */
        (() => {
            const ZONA = '[data-vti-vivo-zona]';
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
            let pedido = null, espera = null;

            const zonaDe = el => el.closest(ZONA) || el.closest('.vti-page');
            const tieneVivo = z => z && z.querySelector('form[data-vti-vivo]');

            function preparar(raiz) {
                // form.submit() no dispara «submit»: se redirige a requestSubmit()
                // para que los onchange="this.form.submit()" de siempre pasen por aquí.
                raiz.querySelectorAll('form[data-vti-vivo]').forEach(f => { f.submit = () => f.requestSubmit(); });
            }

            async function cargar(url, zona, { historia = false } = {}) {
                if (pedido) pedido.abort();
                const este = pedido = new AbortController();
                const activo = document.activeElement;
                const foco = activo && zona.contains(activo) && activo.name && 'selectionStart' in activo
                    ? { name: activo.name, valor: activo.value, ini: activo.selectionStart, fin: activo.selectionEnd } : null;
                zona.classList.add('vx-cargando');
                try {
                    const r = await fetch(url, { headers: { Accept: 'text/html', 'X-VTI-Vivo': '1' }, signal: este.signal, credentials: 'same-origin' });
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
                    const nueva = doc.querySelector(zona.matches(ZONA) ? ZONA : 'main .vti-page');
                    if (!nueva) throw new Error('sin zona');               // sesión vencida: llegó el login
                    if (foco && activo.isConnected && activo.value !== foco.valor) return;   // siguió escribiendo: viene otro pedido
                    zona.innerHTML = nueva.innerHTML;
                    document.dispatchEvent(new CustomEvent('vti:contenido', { detail: zona }));
                    history[historia ? 'pushState' : 'replaceState']({ vtiVivo: true }, '', url);
                    document.title = doc.title || document.title;
                    preparar(zona);
                    if (foco) {
                        const el = zona.querySelector(`[name="${CSS.escape(foco.name)}"]`);
                        // Lo escrito tal cual: el servidor recorta espacios y, sin esto,
                        // el espacio entre dos palabras se perdería a media escritura.
                        if (el) { if ('value' in el && el.type !== 'radio' && el.type !== 'checkbox') el.value = foco.valor; el.focus(); try { el.setSelectionRange(foco.ini, foco.fin); } catch (e) {} }
                    }
                    if (zona.getBoundingClientRect().top < 0) zona.scrollIntoView({ block: 'start' });
                } catch (e) {
                    if (e.name === 'AbortError') return;
                    location.href = url;
                } finally {
                    if (pedido === este) zona.classList.remove('vx-cargando');
                }
            }

            function urlDe(form, boton) {
                const url = new URL(form.getAttribute('action') || location.href, location.href);
                let datos;
                try { datos = new FormData(form, boton); } catch (e) { datos = new FormData(form); }
                const q = new URLSearchParams();
                for (const [k, v] of datos) if (typeof v === 'string' && v !== '') q.append(k, v);
                url.search = q.toString();
                return url.href;
            }

            document.addEventListener('submit', e => {
                const f = e.target.closest?.('form[data-vti-vivo]');
                if (!f || (f.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
                const zona = zonaDe(f);
                if (!zona) return;
                e.preventDefault();
                clearTimeout(espera);
                cargar(urlDe(f, e.submitter), zona, { historia: true });
            });

            // Buscar al escribir (con una pausa, para no pedir por cada tecla).
            document.addEventListener('input', e => {
                const el = e.target;
                const f = el.form;
                if (!f || f.dataset.vtiVivo === undefined || !el.matches('input[type=text], input[type=search], input:not([type])')) return;
                clearTimeout(espera);
                espera = setTimeout(() => cargar(urlDe(f), zonaDe(f)), 350);
            });

            // Enlaces de la misma página dentro de la zona (paginación, orden,
            // «Limpiar», vistas guardadas). En captura, antes que el loader.
            document.addEventListener('click', e => {
                const a = e.target.closest?.('a[href]');
                if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 || a.target || a.hasAttribute('download') || a.dataset.vtiPanel !== undefined) return;
                if (/^(#|javascript:|mailto:)/i.test(a.getAttribute('href')) || a.dataset.bsToggle || a.dataset.noLoader !== undefined) return;
                const zona = zonaDe(a);
                if (!tieneVivo(zona)) return;
                const url = new URL(a.href, location.href);
                if (url.origin !== location.origin || url.pathname !== location.pathname) return;
                e.preventDefault();
                cargar(url.href, zona, { historia: true });
            }, true);

            window.addEventListener('popstate', e => {
                if (!e.state?.vtiVivo) return;
                const zona = zonaDe(document.querySelector('form[data-vti-vivo]') || document.body);
                if (zona) cargar(location.href, zona); else location.reload();
            });
            if (document.querySelector('form[data-vti-vivo]')) history.replaceState({ vtiVivo: true }, '', location.href);

            // ── Vistas guardadas (componente x-vistas) ──
            async function pedir(url, metodo, cuerpo) {
                const r = await fetch(url, { method: metodo, credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: cuerpo ? JSON.stringify(cuerpo) : undefined });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.mensaje || d.message || 'No se pudo guardar');
                return d;
            }

            document.addEventListener('click', e => {
                const nueva = e.target.closest('[data-guardar-vista]');
                if (nueva) {
                    const barra = nueva.closest('[data-vti-vistas]');
                    const campo = document.createElement('input');
                    campo.className = 'vx-vista-input';
                    campo.placeholder = 'Nombre y Enter (Esc cancela)';
                    campo.maxLength = 60;
                    nueva.replaceWith(campo);
                    campo.focus();
                    const volver = () => campo.isConnected && campo.replaceWith(nueva);
                    campo.addEventListener('blur', () => setTimeout(volver, 150));
                    campo.addEventListener('keydown', async ev => {
                        if (ev.key === 'Escape') { ev.preventDefault(); volver(); }
                        if (ev.key !== 'Enter') return;
                        ev.preventDefault();
                        const nombre = campo.value.trim();
                        if (!nombre) return;
                        campo.disabled = true;
                        try {
                            await pedir(barra.dataset.guardar, 'POST', { ruta: barra.dataset.ruta, nombre, consulta: location.search });
                            window.vtiAviso?.(`Vista «${nombre}» guardada.`);
                            cargar(location.href, zonaDe(barra));
                        } catch (err) {
                            campo.disabled = false;
                            window.vtiAviso?.(err.message, 'error');
                        }
                    });
                    return;
                }
                const borrar = e.target.closest('[data-borrar-vista]');
                if (borrar) {
                    const barra = borrar.closest('[data-vti-vistas]');
                    const nombre = borrar.closest('.vx-vista')?.textContent.trim();
                    pedir(barra.dataset.borrar.replace('__ID__', borrar.dataset.borrarVista), 'DELETE')
                        .then(() => { window.vtiAviso?.(`Vista «${nombre}» borrada.`, 'info'); cargar(location.href, zonaDe(barra)); })
                        .catch(err => window.vtiAviso?.(err.message, 'error'));
                }
            });

            preparar(document);
        })();
    </script>
    <script>
        // ── Bloques diferidos ─────────────────────────────────────────────
        // <div data-vti-carga="URL">…esqueleto…</div> se reemplaza por el HTML
        // que devuelva URL. Sirve para lo que depende de un sistema externo (AD,
        // Graph, GLPI, CheckMK): la página sale al tiro y cada bloque llega
        // cuando puede. Funciona también dentro del panel lateral y de las
        // tablas vivas, que avisan con «vti:contenido» al insertar.
        (function () {
            const cargar = (raiz) => {
                raiz.querySelectorAll('[data-vti-carga]:not([data-vti-cargando])').forEach(el => {
                    el.dataset.vtiCargando = '';
                    fetch(el.dataset.vtiCarga, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
                        .then(r => { if (!r.ok) throw new Error(r.status); return r.text(); })
                        .then(html => {
                            const t = document.createElement('template');
                            t.innerHTML = html.trim();
                            const nuevos = [...t.content.children];
                            el.replaceWith(t.content);
                            // Un bloque puede traer otros diferidos adentro.
                            nuevos.forEach(n => n.isConnected && cargar(n.parentElement || document));
                        })
                        .catch(() => {
                            el.removeAttribute('data-vti-carga');
                            el.innerHTML = '<div class="vx-vacio"><i class="bi bi-wifi-off"></i><span>No se pudo cargar esta sección.</span></div>';
                        });
                });
            };
            cargar(document);
            document.addEventListener('vti:contenido', e => cargar(e.detail || document));
        })();
    </script>
    @include('partials._paleta_comandos')
    @endauth
    @stack('scripts')
</body>
</html>
