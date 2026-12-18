@extends('layouts.app')

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
@endpush

@section('content')
<style>
/* as- : asignación rápida */
.as-tabs { display:flex; flex-wrap:wrap; gap:.35rem; }
.as-tabs a { text-decoration:none; font-size:.8rem; padding:.3rem .75rem; border-radius:20px; border:1px solid var(--vti-borde, #e2e8f0);
             color:var(--vti-texto, #334155); background:var(--vti-superficie, #fff); }
.as-tabs a.on { background:#00695a; border-color:#00695a; color:#fff; }
.as-tabs a b { margin-left:.25rem; }
.as-tabla td { vertical-align:top; font-size:.82rem; padding-top:.65rem; padding-bottom:.65rem; }
.as-tabla .sub { display:block; color:var(--vti-suave, #64748b); font-size:.72rem; }
.as-login { font-family:ui-monospace, SFMono-Regular, Menlo, monospace; font-size:.78rem; padding:1px 6px; border-radius:6px;
            background:var(--vti-superficie-2, #f1f5f9); border:1px solid var(--vti-borde, #e2e8f0);
            display:inline-block; max-width:100%; overflow-wrap:anywhere; }
.as-tabla .as-col-equipo { min-width:155px; }
.as-tabla .as-col-alt { width:240px; min-width:190px; max-width:260px; }
.as-tabla .as-col-asignar { min-width:340px; }
.as-logins { display:flex; flex-wrap:wrap; gap:.25rem; }
.as-viejo .as-login { border-style:dashed; color:var(--vti-suave, #64748b); }
.as-mas { width:100%; }
.as-mas summary { width:100%; cursor:pointer; font-size:.72rem; font-weight:600; color:var(--vti-marca); list-style:none; }
.as-mas summary::-webkit-details-marker { display:none; }
.as-mas[open] summary { margin-bottom:.25rem; }
.as-mas[open] { display:flex; flex-wrap:wrap; gap:.25rem; }
.as-sug { display:flex; flex-wrap:wrap; gap:.35rem; margin-bottom:.4rem; }
.as-chip { display:inline-flex; flex-direction:column; align-items:flex-start; gap:0; text-align:left; cursor:pointer;
           border:1px solid var(--vti-marca-borde, #99d5c9); background:var(--vti-marca-suave, #e6f4f1); color:var(--vti-tinta, #1e293b);
           border-radius:10px; padding:.3rem .6rem; font-size:.78rem; line-height:1.25; max-width:290px; }
.as-chip:hover { border-color:#00695a; box-shadow:0 0 0 2px color-mix(in srgb, #00695a 20%, transparent); }
.as-chip b { font-weight:700; }
.as-chip small { color:var(--vti-suave, #64748b); font-size:.68rem; }
.as-chip .pts { font-weight:800; color:#00695a; margin-left:.3rem; }
.as-chip.debil { background:var(--vti-superficie, #fff); border-color:var(--vti-borde, #e2e8f0); }
.as-tag { display:inline-block; font-size:.62rem; font-weight:700; padding:0 5px; border-radius:20px; margin-left:.25rem; vertical-align:1px; }
.as-tag.ya   { background:var(--vti-p-ambar, #fef3c7); color:var(--vti-p-ambar-tx, #92400e); }
.as-tag.nuevo{ background:var(--vti-p-azul, #dbeafe);  color:var(--vti-p-azul-tx, #1e40af); }
.as-buscar { min-width:260px; max-width:360px; }
tr.as-hecho td { background:var(--vti-p-verde, #f0fdf4) !important; }
tr.as-ocupado { opacity:.55; pointer-events:none; }
.as-resultado { color:#15803d; font-weight:600; }
</style>

<div class="container-fluid vti-page">

    <x-encabezado titulo="Asignación rápida" icono="bi-person-plus-fill">
        <span class="small text-muted align-self-center">Equipos de {{ $fuente->label() }} · usuarios de Entra ID</span>
        <form method="POST" action="{{ route('inventario.todos.refrescar') }}" class="d-inline">
            @csrf
            <button class="btn btn-outline-secondary btn-sm" title="Volver a leer Helpdesk"><i class="bi bi-arrow-clockwise"></i></button>
        </form>
    </x-encabezado>

    @include('inventario._filtro_dominio', ['ruta' => 'inventario.asignacion.index', 'conservar' => array_filter(['asignado' => $asignado, 'q' => $q])])

    @foreach($erroresGlpi as $glpiLabel => $glpiError)
        <div class="mb-2 px-3 py-2 rounded-3 small" style="background:var(--vti-p-rojo, #fee2e2);color:var(--vti-p-rojo-tx, #991b1b);border:1px solid var(--vti-p-rojo-bd, #fca5a5)">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>No se pudo leer <strong>{{ $glpiLabel }}</strong>: {{ $glpiError }}
        </div>
    @endforeach
    @if($errorEntra)
        <div class="mb-2 px-3 py-2 rounded-3 small" style="background:var(--vti-p-ambar, #fef3c7);color:var(--vti-p-ambar-tx, #92400e);border:1px solid var(--vti-p-ambar-bd, #fde68a)">
            <i class="bi bi-exclamation-triangle me-1"></i>{{ \Illuminate\Support\Str::limit($errorEntra, 200) }}
        </div>
    @endif

    <x-panel :relleno="false">
        <x-slot:acciones>
            <form method="GET" class="d-flex gap-2">
                <input type="hidden" name="asignado" value="{{ $asignado }}">
                <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="Buscar equipo, serial, login…" style="width:240px">
            </form>
        </x-slot:acciones>

        <div class="px-3 pt-3 pb-2 d-flex flex-wrap gap-3 align-items-center justify-content-between">
            <div class="as-tabs">
                @foreach(['sin' => ['Sin usuario', 'bi-person-dash'], 'con' => ['Con usuario', 'bi-person-check'], 'todos' => ['Todos', 'bi-list-ul']] as $k => [$t, $i])
                    <a href="{{ route('inventario.asignacion.index', array_filter(['asignado' => $k, 'q' => $q])) }}" class="{{ $asignado === $k ? 'on' : '' }}">
                        <i class="bi {{ $i }}"></i> {{ $t }}<b>{{ number_format($conteos[$k]) }}</b>
                    </a>
                @endforeach
            </div>
            <small class="text-muted">
                Un clic en una sugerencia asigna el equipo. Si la persona nunca entró a {{ $fuente->label() }}, se le crea el usuario (nombre = su correo de Microsoft 365).
            </small>
        </div>

        <div class="table-responsive">
            <table class="table mb-0 as-tabla">
                <thead class="table-light">
                    <tr>
                        <th class="as-col-equipo">Equipo</th>
                        <th class="as-col-alt">Usuario alternativo</th>
                        {{-- En «sin usuario» la columna siempre diría lo mismo: se quita y deja espacio --}}
                        @if($asignado !== 'sin')<th>Usuario actual</th>@endif
                        <th class="as-col-asignar">Asignar a</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($filas as $e)
                    @php
                        $ant   = $anteriores[$e->id] ?? null;
                        // Vacío en Helpdesk (inventario sin sesión de Windows): se muestra el del GLPI viejo.
                        [$alternativo, $altViejo] = \App\Services\AsignacionEquipos::alternativo($e, $ant);
                        $login = \App\Services\AsignacionEquipos::login($alternativo);
                        $sug   = $sugerencias[$e->id] ?? [];
                        $logins = collect(preg_split('/[\/,;]+/', $alternativo))
                            ->map(fn ($l) => trim($l))->filter()->unique()->values();
                    @endphp
                    <tr data-equipo="{{ $e->id }}" data-nombre="{{ $e->nombre_equipo }}">
                        <td>
                            <a href="{{ route('inventario.todos.equipos.show', [$e->fuente, $e->id]) }}" class="fw-semibold text-decoration-none" data-vti-panel>{{ $e->nombre_equipo }}</a>
                            <span class="sub">{{ collect([$e->marca, $e->modelo])->filter()->implode(' ') ?: '—' }}{{ $e->numero_serie ? ' · S/N ' . $e->numero_serie : '' }}</span>
                            <span class="sub">
                                {{ $e->dominio_nombre ?: 'sin dominio' }}
                                @if($e->last_contact) · reportó {{ \Carbon\Carbon::parse($e->last_contact)->diffForHumans() }} @endif
                            </span>
                        </td>
                        <td>
                            @if($alternativo !== '')
                                {{-- Un servidor puede traer decenas de cuentas pegadas con «/»:
                                     se muestran una por una y, pasadas 3, el resto se despliega. --}}
                                <div class="as-logins {{ $altViejo ? 'as-viejo' : '' }}" title="{{ $altViejo ? 'Vacío en ' . $fuente->label() . ' (inventariado sin sesión de Windows); este es el del GLPI viejo: ' : '' }}{{ $alternativo }}">
                                    @foreach($logins->take(3) as $l)<span class="as-login">{{ $l }}</span>@endforeach
                                    @if($logins->count() > 3)
                                        <details class="as-mas">
                                            <summary>+{{ $logins->count() - 3 }} más</summary>
                                            @foreach($logins->slice(3) as $l)<span class="as-login">{{ $l }}</span>@endforeach
                                        </details>
                                    @endif
                                </div>
                                @if($altViejo)<span class="sub"><i class="bi bi-clock-history"></i> alternativo del GLPI viejo (vacío en {{ $fuente->label() }})</span>@endif
                                @if($login === '')<span class="sub">login genérico: sin pista</span>@endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                            @if($ant['usuario'] ?? null)
                                <span class="sub" title="Usuario que tiene en el GLPI viejo"><i class="bi bi-clock-history"></i> {{ $ant['usuario'] }}</span>
                            @endif
                        </td>
                        @if($asignado !== 'sin')
                        <td class="as-actual">
                            @if($e->users_id)
                                {{ $e->nombre_usuario ?: $e->usuario_login }}
                                <span class="sub">{{ $e->usuario_login }}</span>
                            @else
                                <span class="text-muted fst-italic">sin usuario</span>
                            @endif
                        </td>
                        @endif
                        <td>
                            @if($sug)
                                <div class="as-sug">
                                    @foreach($sug as $s)
                                        @php $u = $s['usuario']; @endphp
                                        <button type="button" class="as-chip {{ $s['puntaje'] < 80 ? 'debil' : '' }}"
                                                data-entra="{{ $u['id'] }}" data-nombre="{{ $u['nombre'] }}" data-nuevo="{{ $u['glpi_id'] ? 0 : 1 }}"
                                                title="{{ $s['por'] }}{{ $u['cargo'] ? ' · ' . $u['cargo'] : '' }}">
                                            <span><b>{{ $u['nombre'] }}</b><span class="pts">{{ $s['puntaje'] }}</span>
                                                @if($u['equipos'])<span class="as-tag ya">ya tiene {{ $u['equipos'] }}</span>@endif
                                                @if(!$u['glpi_id'])<span class="as-tag nuevo">nuevo en GLPI</span>@endif
                                            </span>
                                            <small>{{ $u['upn'] }}{{ $u['depto'] ? ' · ' . $u['depto'] : '' }}</small>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                            <select class="as-buscar" placeholder="Buscar en Entra ID…"></select>
                            <div class="as-resultado small mt-1"></div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $asignado === 'sin' ? 3 : 4 }}"><x-vacio icono="bi-check2-circle">No hay equipos en esta lista.</x-vacio></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-3 py-2">{{ $filas->links() }}</div>
    </x-panel>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
(function () {
    const URL_USUARIOS = @json(route('inventario.asignacion.usuarios'));
    const URL_ASIGNAR  = @json(url('inventario/asignacion')) + '/';
    const SOLO_SIN     = @json($asignado === 'sin');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const esc  = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    async function asignar(fila, entraId, nombre, nuevo) {
        if (nuevo && !confirm(nombre + ' todavía no tiene usuario en Helpdesk: se va a crear al asignarle el equipo. ¿Seguir?')) return false;

        fila.classList.add('as-ocupado');
        try {
            const r = await fetch(URL_ASIGNAR + fila.dataset.equipo, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ entra_id: entraId }),
            });
            const d = await r.json().catch(() => ({}));
            if (!r.ok || !d.ok) throw new Error(d.error || d.message || 'No se pudo asignar.');

            fila.classList.remove('as-ocupado');
            fila.classList.add('as-hecho');
            const actual = fila.querySelector('.as-actual');   // no existe en «Sin usuario»
            if (actual) actual.innerHTML = esc(d.usuario.nombre) + '<span class="sub">' + esc(d.usuario.upn) + '</span>';
            fila.querySelector('.as-resultado').innerHTML = '<i class="bi bi-check2-circle"></i> Asignado a ' + esc(d.usuario.nombre) + (d.creado ? ' (usuario creado en Helpdesk)' : '');
            vtiAviso(fila.dataset.nombre + ' → ' + d.usuario.nombre);
            // En «Sin usuario» la fila ya no corresponde: se va tras un momento.
            if (SOLO_SIN) setTimeout(() => { fila.style.transition = 'opacity .4s'; fila.style.opacity = 0; setTimeout(() => fila.remove(), 400); }, 1200);
            return true;
        } catch (e) {
            fila.classList.remove('as-ocupado');
            vtiAviso(e.message, 'error');
            return false;
        }
    }

    document.addEventListener('click', function (ev) {
        const chip = ev.target.closest('.as-chip');
        if (!chip) return;
        asignar(chip.closest('tr'), chip.dataset.entra, chip.dataset.nombre, chip.dataset.nuevo === '1');
    });

    function iniciar(raiz) {
        if (!window.TomSelect) return;
        raiz.querySelectorAll('select.as-buscar:not(.tomselected)').forEach(function (sel) {
            const ts = new TomSelect(sel, {
                valueField: 'id', labelField: 'nombre', searchField: ['nombre', 'upn', 'depto', 'cargo'],
                maxOptions: 15, loadThrottle: 300, preload: false,
                shouldLoad: q => q.length >= 2,
                load: function (q, listo) {
                    fetch(URL_USUARIOS + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json()).then(d => listo(Array.isArray(d) ? d : [])).catch(() => listo());
                },
                render: {
                    option: u => '<div><b>' + esc(u.nombre) + '</b>'
                        + (u.equipos ? ' <span class="as-tag ya">ya tiene ' + u.equipos + '</span>' : '')
                        + (!u.glpi_id ? ' <span class="as-tag nuevo">nuevo en GLPI</span>' : '')
                        + '<div class="small text-muted">' + esc(u.upn) + (u.depto ? ' · ' + esc(u.depto) : '') + '</div></div>',
                    item: u => '<div>' + esc(u.nombre) + '</div>',
                    no_results: () => '<div class="no-results small">Nadie con ese nombre en Entra ID.</div>',
                },
                onChange: async function (valor) {
                    if (!valor) return;
                    const u = this.options[valor];
                    const ok = await asignar(sel.closest('tr'), valor, u.nombre, !u.glpi_id);
                    if (!ok) this.clear(true);
                },
            });
        });
    }
    iniciar(document);
    document.addEventListener('vti:contenido', e => iniciar(e.target instanceof Element ? e.target : document));
})();
</script>
@endpush
