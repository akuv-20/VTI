@extends('layouts.app')

@section('content')
@php
    $pct       = fn(int $n) => $total ? round($n * 100 / $total) : 0;
    // Redondeado hacia abajo: 100 % solo cuando no falta ninguno.
    $pctListo  = $total ? (int) floor($completos * 100 / $total) : 0;
    $enlace    = fn(string $v) => route('inventario.todos.completitud', array_filter(['ver' => $v, 'q' => $q]));
    $incompletos = $total - $completos;
    $titulos   = ['incompletos' => 'Equipos con algo pendiente', 'completos' => 'Equipos completos', 'todos' => 'Todos los equipos'];
    $asigna    = auth()->user()->can('acceso_inventario_asignacion');
@endphp
<style>
/* cmp- : completitud del inventario */
.cmp-avance { display:flex; align-items:center; gap:1.2rem; flex-wrap:wrap; }
.cmp-avance .n { font-size:2rem; font-weight:800; line-height:1; color:var(--vti-tinta, #1e293b); }
.cmp-avance .barra { flex:1 1 260px; }
.cmp-avance .progress { height:10px; background:var(--vti-borde, #e2e8f0); }
.cmp-avance .progress-bar { background:#00695a; }
.cmp-kpis { display:grid; grid-template-columns:repeat(auto-fit, minmax(230px, 1fr)); gap:.75rem; margin:1rem 0; }
.cmp-kpis .on { box-shadow:0 0 0 2px var(--vti-marca, #00695a); }
.cmp-tabs { display:flex; flex-wrap:wrap; gap:.35rem; }
.cmp-tabs a { text-decoration:none; font-size:.8rem; padding:.3rem .7rem; border-radius:20px; border:1px solid var(--vti-borde, #e2e8f0);
              color:var(--vti-texto, #334155); background:var(--vti-superficie, #fff); white-space:nowrap; }
.cmp-tabs a.on { background:#00695a; border-color:#00695a; color:#fff; }
.cmp-tabla td { vertical-align:middle; font-size:.82rem; }
.cmp-tabla .sub { display:block; color:var(--vti-suave, #64748b); font-size:.72rem; }
.cmp-falta { display:inline-flex; align-items:center; gap:.25rem; font-size:.72rem; font-weight:600; padding:1px 8px; border-radius:20px; white-space:nowrap;
             background:var(--vti-p-rojo, #fee2e2); color:var(--vti-p-rojo-tx, #b91c1c); border:1px solid var(--vti-p-rojo-bd, #fca5a5); }
</style>

<div class="container-fluid vti-page">
    <x-encabezado titulo="Completitud del inventario" icono="bi-clipboard2-check">
        <form method="GET" action="{{ route('inventario.todos.completitud') }}" class="vti-search" data-vti-vivo>
            <input type="hidden" name="ver" value="{{ $ver }}">
            <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="Buscar equipo, serial o usuario…" aria-label="Buscar" style="width:240px">
        </form>
        @if($conteos['ubicacion'] && \App\Services\FuenteGlpi::enRetiro() && auth()->user()->can('acceso_inventario_migracion'))
            <a href="{{ route('inventario.migracion.ubicaciones') }}" class="btn btn-primary btn-sm"><i class="bi bi-geo-alt me-1"></i>Copiar ubicaciones del GLPI viejo</a>
        @endif
        <form method="POST" action="{{ route('inventario.todos.refrescar') }}">
            @csrf
            <button class="btn btn-outline-secondary btn-sm" title="Los datos se guardan 5 minutos: vuelve a leer GLPI para ver lo que acabas de corregir">
                <i class="bi bi-arrow-clockwise me-1"></i>Volver a leer GLPI
            </button>
        </form>
    </x-encabezado>

    <p class="small text-muted mb-3">
        Solo equipos de {{ $fuente->host() }}.
        @if($etiquetado) No cuenta{{ $etiquetado === 1 ? '' : 'n' }} {{ $etiquetado }} de etiquetado.@endif
    </p>

    @if($error)
        {{-- Sin la clase .alert: el layout borra las .alert a los pocos segundos. --}}
        <div class="mb-3 px-3 py-2 rounded-3 small" style="background:var(--vti-p-rojo, #fee2e2);color:var(--vti-p-rojo-tx, #991b1b);border:1px solid var(--vti-p-rojo-bd, #fca5a5)">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>No se pudo leer {{ $fuente->label() }}: {{ $error }}.
        </div>
    @else

    @include('inventario._filtro_dominio', ['ruta' => 'inventario.todos.completitud', 'conservar' => array_filter(['ver' => $ver, 'q' => $q])])

    <x-panel>
        <div class="cmp-avance">
            <div class="n">{{ $pctListo }}%</div>
            <div class="barra">
                <div class="small mb-1"><strong>{{ number_format($completos) }}</strong> de {{ number_format($total) }} equipos tienen todo al día{{ $q !== '' ? " (búsqueda «{$q}»)" : '' }}</div>
                <div class="progress" role="progressbar" aria-label="Equipos completos" aria-valuenow="{{ $pctListo }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar" style="width:{{ $pctListo }}%"></div>
                </div>
            </div>
        </div>
    </x-panel>

    <div class="cmp-kpis">
        @foreach($definiciones as $k => [$etiqueta, $icono, $tono])
            <x-kpi :etiqueta="$etiqueta" :valor="number_format($conteos[$k])" :tono="$conteos[$k] ? $tono : 'exito'" :icono="$icono"
                   :href="$enlace($k)" :detalle="$pct($conteos[$k]) . '%'" :class="$ver === $k ? 'on' : ''" />
        @endforeach
    </div>

    <x-panel :relleno="false">
        <div class="px-3 pt-3 pb-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong class="small">{{ $titulos[$ver] ?? $definiciones[$ver][0] }} ({{ number_format($filas->total()) }})</strong>
            <div class="cmp-tabs">
                @foreach(['incompletos' => ['Incompletos', $incompletos], 'completos' => ['Completos', $completos], 'todos' => ['Todos', $total]] as $k => [$texto, $n])
                    <a href="{{ $enlace($k) }}" class="{{ $ver === $k ? 'on' : '' }}">{{ $texto }} <b>{{ number_format($n) }}</b></a>
                @endforeach
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 cmp-tabla">
                <thead class="table-light">
                    <tr><th>Equipo</th><th>Usuario</th><th>Usuario alternativo</th><th>Ubicación</th><th>Último reporte del agente</th><th></th></tr>
                </thead>
                <tbody>
                @forelse($filas as $e)
                    @php $f = $faltas[$e->id]; $ultimo = $e->last_contact ? \Carbon\Carbon::parse($e->last_contact) : null; @endphp
                    <tr>
                        <td>
                            <a href="{{ route('inventario.todos.equipos.show', [$e->fuente, $e->id]) }}" class="fw-semibold text-decoration-none" data-vti-panel>{{ $e->nombre_equipo }}</a>
                            <span class="sub">{{ collect([$e->dominio_nombre, $e->numero_serie])->filter()->implode(' · ') ?: '—' }}</span>
                        </td>
                        <td>
                            @if(in_array('usuario', $f, true))
                                <span class="cmp-falta"><i class="bi bi-person-dash"></i>Falta</span>
                                @if($asigna)<a class="small ms-1" href="{{ route('inventario.asignacion.index', ['asignado' => 'sin', 'q' => $e->nombre_equipo]) }}">Asignar</a>@endif
                            @else
                                {{ $e->nombre_usuario ?: $e->usuario_login }}
                            @endif
                        </td>
                        <td>@if(in_array('alternativo', $f, true))<span class="cmp-falta"><i class="bi bi-person-badge"></i>Falta</span>@else{{ $e->usuario_alternativo }}@endif</td>
                        <td>@if(in_array('ubicacion', $f, true))<span class="cmp-falta"><i class="bi bi-geo-alt"></i>Falta</span>@else{{ $e->ubicacion }}@endif</td>
                        <td>
                            @if(!$ultimo)
                                <span class="cmp-falta"><i class="bi bi-wifi-off"></i>Nunca ha reportado</span>
                            @elseif(in_array('agente', $f, true))
                                <span class="cmp-falta"><i class="bi bi-wifi-off"></i>Hace {{ (int) floor($ultimo->diffInDays(now())) }} días</span>
                                <span class="sub">{{ $ultimo->format('d/m/Y') }}</span>
                            @else
                                {{ $ultimo->format('d/m/Y') }}
                            @endif
                        </td>
                        <td class="text-end">
                            <a href="{{ $fuente->urlEquipo($e->id) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm text-nowrap" title="Abrir {{ $e->nombre_equipo }} en {{ $fuente->label() }} para completarlo">
                                <i class="bi bi-box-arrow-up-right me-1"></i>Completar
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-vacio icono="bi-check2-circle">{{ $q !== '' ? 'Ningún equipo coincide con la búsqueda.' : 'No hay equipos en este grupo.' }}</x-vacio></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($filas->hasPages())<div class="px-3 py-2">{{ $filas->links() }}</div>@endif
    </x-panel>
    @endif
</div>
@endsection
