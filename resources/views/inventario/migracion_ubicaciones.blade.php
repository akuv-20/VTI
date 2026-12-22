@extends('layouts.app')

@section('content')
@php
    $origen  = $mig->origen();
    $destino = $mig->destino();
    $total   = $grupos->sum(fn($g) => $g->count());
    $dudosos = $grupos->flatten(1)->filter(fn($e) => $e->aviso)->count();
    $sinPar  = $grupos->filter(fn($g, $u) => !$mapa[$u]);
@endphp
<style>
/* mu- : copiar ubicaciones a Helpdesk */
.mu-nota { padding:.6rem .8rem; border-radius:10px; font-size:.82rem; margin-bottom:1rem;
           background:var(--vti-p-ambar, #fffbeb); color:var(--vti-p-ambar-tx, #78350f); border:1px solid var(--vti-p-ambar-bd, #fcd34d); }
.mu-nota a { color:inherit; font-weight:600; }
.mu-grupo { padding:.8rem 1rem; border-top:1px solid var(--vti-borde, #e2e8f0); }
.mu-grupo:first-child { border-top:0; }
.mu-cab { display:grid; grid-template-columns:auto minmax(200px, 1fr) auto minmax(260px, 1.2fr); gap:.4rem .8rem; align-items:center; }
.mu-cab label { font-size:.86rem; font-weight:600; }
.mu-pista { font-size:.74rem; color:var(--vti-suave, #64748b); margin-top:.25rem; }
.mu-grupo summary { font-size:.76rem; color:var(--vti-suave, #64748b); margin:.35rem 0 0 1.9rem; cursor:pointer; }
.mu-lista { display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:.3rem .8rem; margin:.5rem 0 .2rem 1.9rem; }
.mu-lista label { display:flex; gap:.45rem; font-size:.8rem; min-width:0; }
.mu-lista small { display:block; color:var(--vti-suave, #64748b); font-size:.72rem; overflow-wrap:anywhere; }
.mu-lista .hecho { opacity:.65; }
.mu-lista small.ya { color:var(--vti-p-verde-tx, #166534); font-weight:600; }
.mu-lista small.ojo { color:var(--vti-p-ambar-tx, #92400e); }
.mu-lista small.mal { color:var(--vti-p-rojo-tx, #b91c1c); }
.mu-pie { position:sticky; bottom:0; z-index:5; display:flex; align-items:center; gap:.8rem; flex-wrap:wrap; padding:.6rem 1rem;
          background:var(--vti-superficie, #fff); border-top:1px solid var(--vti-borde, #e2e8f0); }
.mu-avance { flex:1 1 220px; }
.mu-avance .progress { height:8px; background:var(--vti-borde, #e2e8f0); }
.mu-avance .progress-bar { background:#00695a; }
@media (max-width: 767.98px) {
    .mu-cab { grid-template-columns:auto 1fr; }
    .mu-cab > .flecha { display:none; }
    .mu-cab > .a { grid-column:1 / -1; }
    .mu-lista, .mu-grupo summary { margin-left:0; }
}
</style>

<div class="container-fluid vti-page">
    <x-encabezado titulo="Copiar ubicaciones a Helpdesk" icono="bi-geo-alt">
        @can('acceso_inventario')<a href="{{ route('inventario.todos.completitud', ['ver' => 'ubicacion']) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-clipboard2-check me-1"></i>Completitud</a>@endcan
        <a href="{{ route('inventario.migracion.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Migración GLPI</a>
    </x-encabezado>

    <p class="small text-muted mb-3">
        Equipos que en {{ $destino->host() }} no tienen ubicación y en {{ $origen->host() }} sí tenían.
        Solo se cambia la ubicación, y nunca la de un equipo que ya tenga una.
    </p>

    @if($error)
        <div class="mu-nota"><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $error }}</div>
    @elseif($falta === 'config')
        <div class="mu-nota"><i class="bi bi-gear me-1"></i>Falta el App-Token de la API de Helpdesk en Admin → Configuración: puedes revisar la lista, pero no copiar.</div>
    @elseif($falta === 'token')
        <div class="mu-nota"><i class="bi bi-key me-1"></i>Para copiar falta tu token de Helpdesk.
            @can('acceso_inventario_asignacion')<a href="{{ route('inventario.asignacion.index') }}">Ingrésalo en Asignación rápida</a> y vuelve aquí.@else Se ingresa en Asignación rápida; pide acceso a un administrador.@endcan
        </div>
    @endif

    @if(!$error && $grupos->isEmpty())
        <x-panel><x-vacio icono="bi-check2-circle">No queda ninguna ubicación por copiar.</x-vacio></x-panel>
    @elseif(!$error)
    <form method="POST" action="{{ route('inventario.migracion.ubicaciones.copiar') }}" id="mu-form" data-tanda="{{ $tanda }}">
        @csrf
        <x-panel :relleno="false">
            @foreach($grupos as $u => $equipos)
                <div class="mu-grupo">
                    <div class="mu-cab">
                        <input type="checkbox" class="form-check-input mu-todos" id="mu-g{{ $loop->index }}">
                        <label for="mu-g{{ $loop->index }}">{{ $u }} <span class="text-muted fw-normal">· {{ $equipos->count() }}</span></label>
                        <i class="bi bi-arrow-right text-muted flecha"></i>
                        <div class="a">
                            <select name="ubicacion[{{ md5($u) }}]" class="form-select form-select-sm mu-destino" aria-label="Ubicación en Helpdesk para {{ $u }}">
                                <option value="0">Elegir ubicación de Helpdesk…</option>
                                @foreach($destinos as $id => $nombre)
                                    <option value="{{ $id }}" @selected($mapa[$u] === (int) $id)>{{ $nombre }}</option>
                                @endforeach
                            </select>
                            @if(!$mapa[$u] && isset($pistas[$u]))
                                <div class="mu-pista"><i class="bi bi-lightbulb me-1"></i>Los que ya la tienen están en: {{ $pistas[$u]->take(3)->map(fn($n, $nombre) => \Illuminate\Support\Str::after($nombre, ' > ') . " ({$n})")->implode(', ') }}</div>
                            @endif
                        </div>
                    </div>
                    <details>
                        <summary>Ver equipos</summary>
                        <div class="mu-lista">
                            @foreach($equipos as $e)
                                <label>
                                    <input type="checkbox" class="form-check-input flex-shrink-0 mu-uno" name="equipos[]" value="{{ $e->helpdesk_id }}" @if($e->aviso) data-dudoso @endif>
                                    <span class="min-w-0">{{ $e->nombre }}
                                        <small>{{ $e->usuario_origen ?: ($e->contact ?: 'sin usuario') }}</small>
                                        @if($e->aviso)<small class="ojo">{{ $e->aviso }}</small>@endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </details>
                </div>
            @endforeach
            <div class="mu-pie">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="mu-marcar">Marcar todas las que tienen destino</button>
                <button type="button" class="btn btn-link btn-sm" id="mu-limpiar">Quitar marcas</button>
                <div class="mu-avance" id="mu-avance" hidden>
                    <div class="progress" role="progressbar" aria-label="Avance de la copia"><div class="progress-bar" style="width:0"></div></div>
                </div>
                <a href="{{ route('inventario.migracion.ubicaciones') }}" class="btn btn-outline-secondary btn-sm" id="mu-otra" hidden><i class="bi bi-arrow-clockwise me-1"></i>Actualizar la lista</a>
                <span class="small text-muted ms-auto" id="mu-cuenta" aria-live="polite">Ninguno marcado</span>
                <button class="btn btn-primary btn-sm" id="mu-enviar" disabled data-bloqueado="{{ $falta ? 1 : 0 }}"><i class="bi bi-geo-alt me-1"></i>Copiar ubicaciones</button>
            </div>
        </x-panel>
        <p class="small text-muted mt-2">
            {{ $total }} equipos por revisar.@if($sinPar->isNotEmpty()) {{ $sinPar->sum(fn($g) => $g->count()) }} son de ubicaciones sin una del mismo nombre en Helpdesk: elígela tú o créala allá antes.@endif
            @if($dudosos){{ $dudosos }} tienen una advertencia y no se marcan en grupo: revísalos y márcalos uno a uno.@endif
            Lo que elijas se guarda al copiar y sirve también para Cargar a Helpdesk.
        </p>
    </form>
    @endif
</div>
@endsection

@push('scripts')
@include('inventario._tandas')
<script>
(function () {
    const form = document.getElementById('mu-form');
    if (!form) return;
    const enviar = document.getElementById('mu-enviar');
    const cuenta = document.getElementById('mu-cuenta');
    const avance = document.getElementById('mu-avance');
    const barra  = avance.querySelector('.progress-bar');
    const boton  = enviar.innerHTML;
    const equipos = n => n + (n === 1 ? ' equipo' : ' equipos');
    const grupos = Array.from(form.querySelectorAll('.mu-grupo')).map(g => ({
        todos: g.querySelector('.mu-todos'),
        destino: g.querySelector('.mu-destino'),
        unos: Array.from(g.querySelectorAll('.mu-uno')),
    }));
    let copiando = false;

    const libres   = g => g.unos.filter(c => c.dataset.hecho !== '1');
    const marcados = () => grupos.flatMap(g => g.unos.filter(c => c.checked && !c.disabled));

    // Sin destino no se puede marcar: no habría qué copiar.
    function pintar() {
        if (copiando) return;
        grupos.forEach(g => {
            const hay = g.destino.value !== '0';
            g.unos.forEach(c => { c.disabled = !hay || c.dataset.hecho === '1'; if (!hay) c.checked = false; });
            const l = libres(g), n = l.filter(c => c.checked).length;
            g.destino.disabled = !l.length;
            g.todos.disabled = !hay || !l.length;
            const m = l.filter(c => c.dataset.dudoso === undefined).length;
            g.todos.checked = n > 0 && n >= m;
            g.todos.indeterminate = n > 0 && n < m;
        });
        const n = marcados().length;
        cuenta.textContent = n ? n + (n === 1 ? ' marcado' : ' marcados') : 'Ninguno marcado';
        enviar.disabled = enviar.dataset.bloqueado === '1' || !n;
    }
    // Los que tienen una advertencia se marcan uno a uno.
    const marcar = (g, si) => libres(g).forEach(c => { c.checked = si && c.dataset.dudoso === undefined; });

    form.addEventListener('change', ev => {
        const g = grupos.find(x => x.todos === ev.target);
        if (g) marcar(g, ev.target.checked);
        pintar();
    });
    document.getElementById('mu-marcar').addEventListener('click', () => { grupos.forEach(g => marcar(g, g.destino.value !== '0')); pintar(); });
    document.getElementById('mu-limpiar').addEventListener('click', () => { grupos.forEach(g => marcar(g, false)); grupos.forEach(g => g.unos.forEach(c => c.checked = false)); pintar(); });

    function anotar(c, clase, texto) {
        const caja = c.nextElementSibling;
        caja.querySelectorAll('.ya, .mal').forEach(x => x.remove());
        const s = document.createElement('small');
        s.className = clase;
        s.textContent = texto;
        caja.append(s);
    }

    form.addEventListener('submit', async ev => {
        ev.preventDefault();
        const cola = marcados();
        if (copiando || !cola.length) return;
        if (!confirm('¿Poner la ubicación a ' + equipos(cola.length) + ' en Helpdesk? Queda a tu nombre en el historial.')) return;

        copiando = true;
        // Los <select> se leen al mandar la primera tanda: se bloquean con pointer-events, no con disabled.
        form.querySelectorAll('.mu-uno, .mu-todos, #mu-marcar, #mu-limpiar').forEach(x => x.disabled = true);
        grupos.forEach(g => g.destino.style.pointerEvents = 'none');
        enviar.disabled = true;
        enviar.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Copiando…';
        avance.hidden = false;

        const { listos, malos, faltaron, motivo } = await vtiTandas({
            form, cola, tanda: Number(form.dataset.tanda),
            avance: (n, t) => {
                barra.style.width = Math.round(n * 100 / t) + '%';
                cuenta.textContent = 'Copiando ' + n + ' de ' + t + '… no cierres esta página';
            },
            bien: c => { c.checked = false; c.dataset.hecho = '1'; c.closest('label').classList.add('hecho'); anotar(c, 'ya', 'Ubicación copiada'); },
            mal: (c, m) => { anotar(c, 'mal', 'No se copió: ' + m); c.closest('details').open = true; },
        });

        copiando = false;
        grupos.forEach(g => g.destino.style.pointerEvents = '');
        form.querySelectorAll('#mu-marcar, #mu-limpiar').forEach(x => x.disabled = false);
        enviar.innerHTML = boton;
        avance.hidden = true;
        document.getElementById('mu-otra').hidden = false;
        pintar();

        let texto = (listos ? equipos(listos) : 'Ningún equipo') + (listos <= 1 ? ' quedó' : ' quedaron') + ' con su ubicación en Helpdesk.';
        if (malos) texto += ' ' + malos + (malos === 1 ? ' no se pudo' : ' no se pudieron') + ': el motivo está junto a cada equipo.';
        if (motivo) texto += ' La copia se detuvo y faltaron ' + faltaron + ': ' + motivo + ' Actualiza la lista antes de seguir.';
        window.vtiAviso(texto, motivo ? 'error' : (malos ? 'aviso' : 'exito'));
    });
    pintar();
})();
</script>
@endpush
