{{--
    Paleta de comandos: Ctrl+K (⌘K en Mac), «/» fuera de un campo de texto, o
    el botón «Buscar» de la barra superior.

    Busca en tres fuentes:
      - Páginas: los enlaces del menú lateral, que ya vienen filtrados por los
        permisos del usuario. Se leen del DOM al abrir, así un módulo nuevo
        aparece solo.
      - Acciones: atajos a formularios de creación, también según permisos.
      - Registros: líneas, usuarios, equipos, facturas y sitios, pedidos a la
        ruta `buscar` (BuscadorController) mientras se escribe.
    Con la búsqueda vacía muestra lo último abierto desde la paleta.
--}}
@php
    $cpUser = auth()->user();
    $cpAcciones = collect([
        ['Nueva factura',              'facturas.create',              'bi-receipt'],
        ['Nueva entrega de facturas',  'entregas_facturas.create',     'bi-box-arrow-up-right'],
        ['Nueva línea telefónica',     'lineas_telefonicas.create',    'bi-telephone-plus'],
        ['Nuevo celular',              'equipos.create',               'bi-phone'],
        ['Nueva persona',              'usuarios_telefonicos.create',  'bi-person-plus'],
        ['Nueva importación Entel',    'importaciones_entel.create',   'bi-upload'],
        ['Nueva importación Movistar', 'importaciones_movistar.create','bi-upload'],
        ['Nueva importación WOM',      'importaciones_wom.create',     'bi-upload'],
    ])->filter(fn($a) => \Illuminate\Support\Facades\Route::has($a[1]) && $cpUser->tieneAcceso($a[1]))
      ->map(fn($a) => ['titulo' => $a[0], 'url' => route($a[1]), 'icono' => $a[2]])
      ->values()->all();
    // Pantallas que en el menú son pestañas de una sección (config/pestanas.php):
    // el menú ya no las nombra, pero se tienen que poder buscar igual.
    $cpPestanas = collect(array_keys(config('pestanas', [])))
        ->flatMap(fn($k) => \App\Support\Pestanas::permitidas($k)->map(fn($t) => [
            'titulo' => $t['texto'], 'detalle' => config("pestanas.{$k}.nombre", ''),
            'url' => route($t['ruta']), 'icono' => $t['icono'], 'tipo' => 'Página',
        ]))->values()->all();
@endphp
<style>
    .cp-fondo { position:fixed; inset:0; z-index:2000; background:rgba(15,23,42,.45); backdrop-filter:blur(2px);
                display:none; align-items:flex-start; justify-content:center; padding:12vh 16px 16px; }
    .cp-fondo.abierta { display:flex; }
    .cp-caja { width:min(640px, 100%); background:var(--vti-superficie, #fff); border-radius:14px; overflow:hidden;
               box-shadow:0 30px 70px -20px rgba(15,23,42,.55); display:flex; flex-direction:column; max-height:min(560px, 76vh); }
    .cp-entrada { display:flex; align-items:center; gap:10px; padding:12px 16px; border-bottom:1px solid var(--vti-borde, #e2e8f0); }
    .cp-entrada > i { color:var(--vti-suave, #94a3b8); font-size:1.05rem; }
    .cp-entrada input { flex:1; border:0; outline:0; font-size:1rem; color:var(--vti-tinta, #0f172a); background:transparent; min-width:0; }
    .cp-entrada .cp-carga { width:16px; height:16px; border:2px solid var(--vti-borde, #cbd5e1); border-top-color:var(--vti-marca); border-radius:50%;
                            animation:spin .7s linear infinite; visibility:hidden; }
    .cp-entrada .cp-carga.si { visibility:visible; }
    .cp-kbd { font:600 .7rem/1 system-ui, sans-serif; color:var(--vti-suave, #64748b); border:1px solid var(--vti-borde, #cbd5e1); border-bottom-width:2px;
              border-radius:5px; padding:3px 6px; background:var(--vti-superficie-2, #f8fafc); white-space:nowrap; }
    .cp-lista { overflow-y:auto; padding:6px; flex:1; }
    .cp-grupo { font-size:.7rem; font-weight:700; color:var(--vti-suave, #94a3b8); padding:10px 10px 4px; }
    .cp-item { display:flex; align-items:center; gap:12px; padding:9px 10px; border-radius:9px; color:var(--vti-tinta, #0f172a);
               text-decoration:none; cursor:pointer; }
    .cp-item:hover { color:var(--vti-tinta, #0f172a); }
    .cp-item.sel { background:var(--vti-marca-suave); }
    .cp-item .cp-ico { width:30px; height:30px; flex:none; border-radius:8px; background:var(--vti-superficie-2, #f1f5f9); color:var(--vti-texto, #475569);
                       display:grid; place-items:center; font-size:.95rem; }
    .cp-item.sel .cp-ico { background:#00695a; color:#fff; }
    .cp-item .cp-txt { flex:1; min-width:0; display:flex; flex-direction:column; }
    .cp-item .cp-tit { font-size:.88rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .cp-item .cp-det { font-size:.76rem; color:var(--vti-suave, #64748b); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .cp-item .cp-tipo { font-size:.68rem; font-weight:600; color:var(--vti-marca); background:var(--vti-marca-suave); border-radius:5px; padding:2px 7px; white-space:nowrap; }
    .cp-item.sel .cp-tipo { background:var(--vti-superficie, #fff); }
    .cp-item mark { background:none; color:var(--vti-marca); padding:0; }
    .cp-vacio { padding:28px 16px; text-align:center; color:var(--vti-suave, #64748b); font-size:.88rem; }
    .cp-pie { display:flex; flex-wrap:wrap; gap:6px 16px; padding:8px 16px; border-top:1px solid var(--vti-borde, #e2e8f0); color:var(--vti-suave, #64748b); font-size:.74rem; background:var(--vti-superficie-2, #f8fafc); }
    .cp-pie span { display:flex; align-items:center; gap:5px; }

    /* Botón de la barra superior */
    .vti-buscar { margin-left:auto; display:flex; align-items:center; gap:8px; height:34px; padding:0 8px 0 12px;
                  border:1px solid var(--vti-borde); border-radius:9px; background:var(--vti-superficie-2); color:var(--vti-suave); font-size:.84rem; cursor:pointer;
                  min-width:220px; transition:border-color .15s, background .15s; }
    .vti-buscar:hover { border-color:var(--vti-marca-borde); background:var(--vti-superficie); }
    .vti-buscar span { flex:1; text-align:left; }
    .vti-buscar + .vti-user-menu { margin-left:0; }
    /* Según el ancho de la barra (container «topbar» del layout), no de la pantalla. */
    @container topbar (max-width: 1080px) { .vti-buscar { min-width:0; padding:0 10px; } .vti-buscar span, .vti-buscar .cp-kbd { display:none; } }
    @media (max-width: 600px) { .cp-fondo { padding-top:8px; } .cp-caja { max-height:calc(100vh - 16px); } .cp-pie { display:none; } }
</style>

<div class="cp-fondo" id="cpFondo" aria-hidden="true">
    <div class="cp-caja" role="dialog" aria-modal="true" aria-label="Buscar en el VTI">
        <div class="cp-entrada">
            <i class="bi bi-search"></i>
            <input type="text" id="cpQ" placeholder="Busca una página, una línea, un equipo, una persona…" autocomplete="off"
                   spellcheck="false" role="combobox" aria-expanded="true" aria-controls="cpLista" aria-autocomplete="list">
            <span class="cp-carga" id="cpCarga"></span>
            <span class="cp-kbd">Esc</span>
        </div>
        <div class="cp-lista" id="cpLista" role="listbox"></div>
        <div class="cp-pie">
            <span><span class="cp-kbd">↑</span><span class="cp-kbd">↓</span> moverse</span>
            <span><span class="cp-kbd">Enter</span> abrir</span>
            <span><span class="cp-kbd">Ctrl</span>+<span class="cp-kbd">Enter</span> en otra pestaña</span>
        </div>
    </div>
</div>

<script>
(() => {
    const URL_BUSCAR = @json(route('buscar'));
    const ACCIONES   = @json($cpAcciones);
    const PESTANAS   = @json($cpPestanas);
    const CLAVE_RECIENTES = 'vti_paleta_recientes';
    const fondo = document.getElementById('cpFondo'), q = document.getElementById('cpQ');
    const lista = document.getElementById('cpLista'), carga = document.getElementById('cpCarga');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
    const norm = s => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

    let paginas = [], remotos = [], items = [], sel = 0, pedido = null, espera = null, ultimoTexto = '';

    // Preferencias: se ejecutan aquí mismo, sin navegar. Solo aparecen al buscarlas.
    const PREFERENCIAS = [
        { titulo: 'Tema claro',      detalle: 'apariencia modo luz',            icono: 'bi-sun',                 ejecutar: () => window.vtiTema?.('claro') },
        { titulo: 'Tema oscuro',     detalle: 'apariencia modo noche dark',     icono: 'bi-moon-stars',          ejecutar: () => window.vtiTema?.('oscuro') },
        { titulo: 'Tema del sistema', detalle: 'apariencia automático',         icono: 'bi-circle-half',         ejecutar: () => window.vtiTema?.('sistema') },
        { titulo: 'Vista compacta',  detalle: 'densidad más filas',             icono: 'bi-list',                ejecutar: () => window.vtiDensidad?.('compacta') },
        { titulo: 'Vista normal',    detalle: 'densidad espaciada',             icono: 'bi-distribute-vertical', ejecutar: () => window.vtiDensidad?.('normal') },
        // En el inicio abre el modo edición ahí mismo; desde otra página, va y lo abre.
        { titulo: 'Personalizar inicio', detalle: 'ordenar ocultar paneles dashboard', icono: 'bi-sliders',
          ejecutar: () => window.vtiPersonalizarInicio ? window.vtiPersonalizarInicio() : (location.href = @json(route('home')) + '?personalizar=1') },
    ].map(p => ({ ...p, url: '#', tipo: 'Preferencia' }));

    // Páginas: los enlaces del menú (ya filtrados por permisos), con su grupo.
    function leerMenu() {
        const vistos = new Set();
        paginas = [...document.querySelectorAll('.vti-sidebar a[href]')].map(a => {
            const titulo = (a.querySelector('.sb-text')?.textContent || a.textContent).trim().replace(/\s+/g, ' ');
            const grupo  = a.closest('.vti-nav-group')?.querySelector('.vti-nav-group-toggle .sb-text, .vti-nav-group-toggle')?.textContent.trim().replace(/\s+/g, ' ') || '';
            const icono  = [...(a.querySelector('i.bi')?.classList || [])].find(c => c.startsWith('bi-')) || 'bi-file-earmark';
            return { titulo, detalle: grupo, url: a.href, icono, tipo: 'Página' };
        }).filter(p => p.titulo && p.url && !p.url.endsWith('#') && !vistos.has(p.url) && vistos.add(p.url));
        // Las pestañas que no son ya un enlace del menú, con su sección como detalle.
        paginas = paginas.concat(PESTANAS.filter(p => !vistos.has(p.url) && vistos.add(p.url)));
    }

    function recientes() {
        try { return JSON.parse(localStorage.getItem(CLAVE_RECIENTES) || '[]'); } catch (e) { return []; }
    }
    function recordar(it) {
        try {
            const r = recientes().filter(x => x.url !== it.url);
            r.unshift({ titulo: it.titulo, detalle: it.detalle, url: it.url, icono: it.icono, tipo: it.tipo });
            localStorage.setItem(CLAVE_RECIENTES, JSON.stringify(r.slice(0, 6)));
        } catch (e) {}
    }

    // Coincide si cada palabra buscada aparece en el título o el detalle.
    const coincide = (it, palabras) => { const t = norm(`${it.titulo} ${it.detalle}`); return palabras.every(p => t.includes(p)); };
    // Marca cada palabra buscada dentro del texto (sin tildes ni mayúsculas al comparar).
    function resaltar(texto, palabras) {
        texto = String(texto ?? '');
        const n = norm(texto);
        if (n.length !== texto.length) return esc(texto);   // texto con caracteres combinados: sin resaltar
        const marca = new Array(texto.length).fill(false);
        palabras.filter(p => p.length > 1).forEach(p => {
            for (let i = n.indexOf(p); i >= 0; i = n.indexOf(p, i + p.length)) marca.fill(true, i, i + p.length);
        });
        let html = '', dentro = false;
        for (let i = 0; i < texto.length; i++) {
            if (marca[i] !== dentro) { html += marca[i] ? '<mark>' : '</mark>'; dentro = marca[i]; }
            html += esc(texto[i]);
        }
        return html + (dentro ? '</mark>' : '');
    }

    function pintar() {
        const texto = q.value.trim(), palabras = norm(texto).split(/\s+/).filter(Boolean);
        const grupos = [];
        if (!palabras.length) {
            const r = recientes();
            if (r.length) grupos.push(['Abierto hace poco', r]);
            if (ACCIONES.length) grupos.push(['Acciones', ACCIONES.map(a => ({ ...a, detalle: '', tipo: 'Acción' })).slice(0, 4)]);
        } else {
            const pg = paginas.filter(p => coincide(p, palabras)).slice(0, 6);
            const ac = ACCIONES.map(a => ({ ...a, detalle: '', tipo: 'Acción' })).filter(a => coincide(a, palabras)).slice(0, 4);
            if (pg.length) grupos.push(['Páginas', pg]);
            if (ac.length) grupos.push(['Acciones', ac]);
            const pf = PREFERENCIAS.filter(p => coincide(p, palabras)).slice(0, 3);
            if (pf.length) grupos.push(['Preferencias', pf]);
            if (remotos.length) grupos.push(['Registros', remotos]);
        }
        items = grupos.flatMap(g => g[1]);
        sel = Math.min(sel, Math.max(0, items.length - 1));
        if (!items.length) {
            lista.innerHTML = palabras.length
                ? `<div class="cp-vacio">${carga.classList.contains('si') ? 'Buscando…' : 'Nada coincide con «' + esc(texto) + '»'}</div>`
                : '<div class="cp-vacio">Escribe para buscar páginas, líneas, equipos, facturas o sitios.</div>';
            return;
        }
        let k = 0;
        lista.innerHTML = grupos.map(([nombre, its]) => `<div class="cp-grupo">${esc(nombre)}</div>` + its.map(it => {
            const i = k++;
            return `<a class="cp-item${i === sel ? ' sel' : ''}" role="option" id="cp-op-${i}" data-i="${i}" href="${esc(it.url)}" aria-selected="${i === sel}">
                <span class="cp-ico"><i class="bi ${esc(it.icono || 'bi-file-earmark')}"></i></span>
                <span class="cp-txt"><span class="cp-tit">${resaltar(it.titulo, palabras)}</span>${it.detalle ? `<span class="cp-det">${resaltar(it.detalle, palabras)}</span>` : ''}</span>
                <span class="cp-tipo">${esc(it.tipo)}</span></a>`;
        }).join('')).join('');
        q.setAttribute('aria-activedescendant', `cp-op-${sel}`);
    }

    // Registros del servidor: espera a que se deje de escribir y cancela el pedido anterior.
    function buscarRemoto() {
        const texto = q.value.trim();
        clearTimeout(espera);
        if (pedido) pedido.abort();
        if (texto.length < 2) { remotos = []; carga.classList.remove('si'); return; }
        carga.classList.add('si');
        espera = setTimeout(async () => {
            pedido = new AbortController();
            try {
                const r = await fetch(`${URL_BUSCAR}?q=${encodeURIComponent(texto)}`, { headers: { Accept: 'application/json' }, signal: pedido.signal });
                if (!r.ok) throw new Error(r.status);
                const d = await r.json();
                if (q.value.trim() !== texto) return;
                remotos = d.resultados || [];
            } catch (e) {
                if (e.name === 'AbortError') return;
                remotos = [];
            }
            carga.classList.remove('si');
            pintar();
        }, 180);
    }

    function abrir() {
        if (fondo.classList.contains('abierta')) return;
        leerMenu();
        fondo.classList.add('abierta');
        fondo.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        q.value = ''; remotos = []; sel = 0;
        pintar();
        setTimeout(() => q.focus(), 0);
    }
    function cerrar() {
        fondo.classList.remove('abierta');
        fondo.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        if (pedido) pedido.abort();
    }
    function ir(i, nuevaPestana) {
        const it = items[i];
        if (!it) return;
        if (it.ejecutar) { cerrar(); it.ejecutar(); return; }
        recordar(it);
        if (nuevaPestana) { window.open(it.url, '_blank'); return; }
        cerrar();
        window.location.href = it.url;
    }

    q.addEventListener('input', () => { sel = 0; pintar(); buscarRemoto(); });
    q.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!items.length) return;
            sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
            pintar();
            document.getElementById(`cp-op-${sel}`)?.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') {
            e.preventDefault();
            ir(sel, e.ctrlKey || e.metaKey);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            cerrar();
        }
    });
    lista.addEventListener('click', e => {
        const a = e.target.closest('.cp-item');
        if (!a) return;
        e.preventDefault();
        ir(+a.dataset.i, e.ctrlKey || e.metaKey);
    });
    lista.addEventListener('auxclick', e => {
        const a = e.target.closest('.cp-item');
        if (a && e.button === 1 && !items[+a.dataset.i]?.ejecutar) recordar(items[+a.dataset.i]);   // clic central: el navegador abre la pestaña
    });
    lista.addEventListener('mousemove', e => {
        const a = e.target.closest('.cp-item');
        if (a && +a.dataset.i !== sel) { sel = +a.dataset.i; lista.querySelectorAll('.cp-item').forEach(x => x.classList.toggle('sel', +x.dataset.i === sel)); }
    });
    fondo.addEventListener('mousedown', e => { if (e.target === fondo) cerrar(); });

    document.addEventListener('keydown', e => {
        const escribiendo = e.target.closest?.('input, textarea, select, [contenteditable="true"]');
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            fondo.classList.contains('abierta') ? cerrar() : abrir();
        } else if (e.key === '/' && !escribiendo && !e.ctrlKey && !e.metaKey && !e.altKey) {
            e.preventDefault();
            abrir();
        }
    });
    document.getElementById('vtiBuscarBtn')?.addEventListener('click', abrir);

    // En Mac el atajo es ⌘K: el botón lo dice así.
    if (/Mac|iPhone|iPad/.test(navigator.platform)) document.querySelectorAll('.vti-buscar .cp-kbd').forEach(k => k.textContent = '⌘ K');
})();
</script>
