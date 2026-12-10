@extends('layouts.app')

@section('content')
<div class="container-fluid vti-page">
    @include('enlaces.incidencias._estilos')
    <style>
        .ei-kpis { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:.75rem; margin-bottom:1rem; }
        .ei-fila-abierta td:first-child { box-shadow:inset 3px 0 0 var(--vti-coral, #e8590c); }
        .ei-motivo { max-width:280px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .ei-filtros select { width:auto; }
    </style>

    <x-encabezado titulo="Incidencias de enlaces" icono="bi-exclamation-triangle">
        @include('enlaces._info_boton')
        <a href="{{ route('enlaces.incidencias.create') }}" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Registrar incidencia</a>
    </x-encabezado>

    <div class="ei-kpis">
        <x-kpi etiqueta="Abiertas" :valor="$kpi['abiertas']" :tono="$kpi['abiertas'] ? 'peligro' : 'exito'" icono="bi-exclamation-circle"
               :href="route('enlaces.incidencias.index', ['estado' => 'abierta'])" />
        <x-kpi etiqueta="Este mes" :valor="$kpi['mes']" tono="info" icono="bi-calendar-event" />
        <x-kpi etiqueta="Este año" :valor="$kpi['anio']" tono="neutro" icono="bi-calendar3"
               :href="route('enlaces.incidencias.index', ['anio' => now(\App\Support\ZonaHoraria::actual())->year])" />
        <x-kpi etiqueta="Reiteradas este año" :valor="$kpi['reiteradas']" tono="aviso" icono="bi-arrow-repeat"
               title="Otra incidencia del mismo servicio en los 30 días anteriores"
               :href="route('enlaces.incidencias.index', ['anio' => now(\App\Support\ZonaHoraria::actual())->year, 'reiteradas' => 1])" />
    </div>

    <x-vistas ruta="enlaces.incidencias.index" />
    <form action="{{ route('enlaces.incidencias.index') }}" method="GET" class="mb-3 ei-filtros" data-vti-vivo>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input type="text" name="buscar" class="form-control form-control-sm" style="max-width:300px"
                   placeholder="Ticket, motivo, solución, técnico…" value="{{ request('buscar') }}">

            <div class="btn-group btn-group-sm" role="group">
                @foreach(['' => 'Todas', 'abierta' => 'Abiertas', 'cerrada' => 'Cerradas'] as $v => $t)
                    <input type="radio" class="btn-check" name="estado" id="est_{{ $v ?: 'todas' }}" value="{{ $v }}" {{ (string) $estado === $v ? 'checked' : '' }} onchange="this.form.requestSubmit()">
                    <label class="btn btn-outline-secondary fw-semibold" for="est_{{ $v ?: 'todas' }}">{{ $t }}</label>
                @endforeach
            </div>

            <select name="servicio" class="form-select form-select-sm" onchange="this.form.requestSubmit()">
                <option value="">Todos los servicios</option>
                @foreach($servicios as $s)
                    <option value="{{ $s->id }}" @selected(request('servicio') == $s->id)>{{ $s->nombre }}{{ $s->activo ? '' : ' (inactivo)' }}</option>
                @endforeach
            </select>

            <select name="categoria" class="form-select form-select-sm" onchange="this.form.requestSubmit()">
                <option value="">Todas las categorías</option>
                @foreach(\App\Models\EnlaceIncidencia::CATEGORIAS as $k => $c)
                    <option value="{{ $k }}" @selected(request('categoria') === $k)>{{ $c['texto'] }}</option>
                @endforeach
                <option value="sin" @selected(request('categoria') === 'sin')>Sin categoría</option>
            </select>

            <select name="anio" class="form-select form-select-sm" onchange="this.form.requestSubmit()">
                <option value="">Todos los años</option>
                @foreach($anios as $a)
                    <option value="{{ $a }}" @selected($anio == $a)>{{ $a }}</option>
                @endforeach
            </select>

            <div class="form-check form-switch ms-1 mb-0">
                <input class="form-check-input" type="checkbox" role="switch" name="reiteradas" id="reiteradas" value="1" @checked(request()->boolean('reiteradas')) onchange="this.form.requestSubmit()">
                <label class="form-check-label small" for="reiteradas">Solo reiteradas</label>
            </div>

            <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button>
            @if(collect(request()->except('page'))->filter()->isNotEmpty())
                <a href="{{ route('enlaces.incidencias.index') }}" class="btn btn-outline-secondary btn-sm" data-vti-vivo-enlace>Limpiar</a>
            @endif
        </div>
    </form>

    <div class="vti-table-wrapper">
        <table class="vti-table">
            <thead>
                <tr>
                    <th>Reportada</th>
                    <th>Servicio</th>
                    <th>N° ticket</th>
                    <th>Categoría</th>
                    <th>Motivo</th>
                    <th>Reportó</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($incidencias as $i)
                <tr @class(['ei-fila-abierta' => $i->estado === 'abierta'])>
                    <td class="text-nowrap">
                        <a href="{{ route('enlaces.incidencias.show', $i) }}" class="text-decoration-none fw-semibold" data-vti-panel>
                            {{ \App\Models\EnlaceIncidencia::fechaTexto($i->abierta_at, $i->hora_desconocida) }}
                        </a>
                        @if($i->abierta_at)<span class="ei-sub">{{ $i->abierta_at->locale('es')->diffForHumans() }}</span>@endif
                    </td>
                    <td>
                        {{ $i->servicio->nombre ?? '—' }}
                        @if($i->reiterada)<span class="ei-reit" title="El mismo servicio tuvo otra incidencia en los 30 días anteriores"><i class="bi bi-arrow-repeat"></i>Reiterada</span>@endif
                        @if($i->servicio?->codigo_servicio)<span class="ei-sub font-monospace">{{ $i->servicio->codigo_servicio }}</span>@endif
                    </td>
                    <td class="ei-ticket">{{ $i->numero_ticket ?? '—' }}</td>
                    <td>@include('enlaces.incidencias._categoria', ['cat' => $i->categoria])</td>
                    <td><div class="ei-motivo" title="{{ $i->motivo }}">{{ $i->motivo ?? '—' }}</div></td>
                    <td class="text-nowrap" title="{{ $i->nombre_reportado_por }}">{{ $i->nombre_corto_reportado_por ?? '—' }}</td>
                    <td>
                        @if($i->estado === 'abierta')
                            <span class="ei-est ei-est-abierta">Abierta</span>
                            @if(!is_null($i->minutos_abierta))<span class="ei-sub">hace {{ \App\Models\EnlaceIncidencia::duracion($i->minutos_abierta) }}</span>@endif
                        @else
                            <span class="ei-est ei-est-cerrada"><i class="bi bi-check-circle-fill"></i>Cerrada</span>
                            @if($d = \App\Models\EnlaceIncidencia::duracion($i->minutos_resolucion))<span class="ei-sub">en {{ $d }}</span>@endif
                        @endif
                    </td>
                </tr>
                @empty
                <tr class="vti-empty"><td colspan="7">No hay incidencias que coincidan con el filtro.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="vti-footer">
        <span>{{ $incidencias->total() }} incidencia(s)</span>
        {{ $incidencias->links() }}
    </div>
</div>
@include('enlaces._info')
@endsection
