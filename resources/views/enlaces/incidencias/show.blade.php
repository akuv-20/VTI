@extends('layouts.app')

@use('App\Models\EnlaceIncidencia', 'EI')

@section('content')
@php
    $i = $incidencia;
    $s = $i->servicio;
    $abierta = $i->estado === 'abierta';
@endphp
<div class="container-fluid vti-page">
    @include('enlaces.incidencias._estilos')
    <style>
        .ei-ficha { max-width:960px; margin:0 auto; display:grid; gap:1rem; }
        .ei-estado-big { display:flex; align-items:center; gap:.8rem; flex-wrap:wrap; padding:.8rem 1rem; border-radius:10px;
            background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde, #e2e8f0); }
        .ei-estado-big .ei-est { font-size:.95rem; }
        .ei-estado-big .ei-dur { color:var(--vti-suave, #64748b); font-size:.85rem; }
        .ei-otras { list-style:none; margin:0; padding:0; }
        .ei-otras li { display:flex; gap:.6rem; align-items:center; padding:.4rem 0; border-bottom:1px solid var(--vti-borde, #eef2f7); font-size:.85rem; }
        .ei-otras li:last-child { border-bottom:0; }
        .ei-otras .f { width:6.5rem; flex:none; font-variant-numeric:tabular-nums; }
        .ei-otras .m { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; color:var(--vti-suave, #64748b); }
    </style>

    <x-encabezado titulo="Incidencia · {{ $s->nombre ?? '—' }}" icono="bi-exclamation-triangle" :ancho="960">
        <x-slot:insignias>
            @if($i->numero_ticket)<span class="badge bg-secondary ms-2 font-monospace" style="font-size:.7rem;vertical-align:middle">#{{ $i->numero_ticket }}</span>@endif
        </x-slot:insignias>
        @include('enlaces._info_boton')
        <a href="{{ route('enlaces.incidencias.edit', $i) }}" class="btn btn-warning btn-sm"><i class="bi bi-pencil-fill me-1"></i>Editar</a>
        <a href="{{ route('enlaces.incidencias.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>

    <div class="ei-ficha">
        <div class="ei-estado-big">
            @if($abierta)
                <span class="ei-est ei-est-abierta">Abierta</span>
                @if(!is_null($i->minutos_abierta))<span class="ei-dur">hace {{ EI::duracion($i->minutos_abierta) }}</span>@endif
            @else
                <span class="ei-est ei-est-cerrada"><i class="bi bi-check-circle-fill"></i>Cerrada</span>
                @if($d = EI::duracion($i->minutos_resolucion))
                    <span class="ei-dur">resuelta en {{ $d }}</span>
                @elseif(!$i->cerrada_at)
                    <span class="ei-dur">sin fecha de cierre (histórico)</span>
                @endif
            @endif
            @include('enlaces.incidencias._categoria', ['cat' => $i->categoria])
            @if($reiterada)<span class="ei-reit" title="El mismo servicio tuvo otra incidencia en los 30 días anteriores"><i class="bi bi-arrow-repeat"></i>Reiterada</span>@endif
            @if($i->origen === 'excel')<span class="ei-sub ms-auto" title="Fila {{ $i->excel_fila }} de la hoja Registro">Importada del Excel</span>@endif
        </div>

        <x-panel titulo="Datos" icono="bi-info-circle">
            <x-datos>
                <x-dato etiqueta="Servicio">{{ $s->nombre ?? '' }}</x-dato>
                <x-dato etiqueta="Código de servicio" mono>{{ $s->codigo_servicio ?? '' }}</x-dato>
                <x-dato etiqueta="Proveedor">{{ $s->compania->nombre ?? '' }}</x-dato>
                <x-dato etiqueta="Tipo · velocidad">{{ trim(($s->tipo ?? '') . ' ' . ($s->velocidad ?? '')) }}</x-dato>
                <x-dato etiqueta="N° de incidencia" mono>{{ $i->numero_ticket }}</x-dato>
                <x-dato etiqueta="Reportada el">{{ EI::fechaTexto($i->abierta_at, $i->hora_desconocida) }}</x-dato>
                <x-dato etiqueta="Reportó">{{ $i->nombre_reportado_por }}</x-dato>
                <x-dato etiqueta="Ejecutivo de Entel">{{ $i->tecnico_proveedor }}</x-dato>
                <x-dato etiqueta="Técnico en terreno">{{ $i->tecnico_terreno }}</x-dato>
                @if($s?->sitio)
                    <x-dato etiqueta="Sitio"><a href="{{ route('admin.sitios.resumen', $s->sitio) }}" class="text-decoration-none">{{ $s->sitio->nombre }}</a></x-dato>
                @endif
                <x-dato etiqueta="Motivo" ancho="completo">{{ $i->motivo }}</x-dato>
                @if(!$abierta && $i->cerrada_at)
                    <x-dato etiqueta="Cerrada el">{{ $i->cerrada_at ? EI::fechaTexto($i->cerrada_at, $i->cierre_hora_desconocida) : '' }}</x-dato>
                    <x-dato etiqueta="Cerró">{{ $i->cerradaPor->name ?? '' }}</x-dato>
                @endif
                @if($i->solucion)
                    <x-dato etiqueta="Solución / observación" ancho="completo">{{ $i->solucion }}</x-dato>
                @endif
                @if($i->referencia_anterior)
                    <x-dato etiqueta="Referencia anterior">{{ $i->referencia_anterior }}</x-dato>
                @endif
            </x-datos>
        </x-panel>

        @if($abierta)
        <x-panel titulo="Cerrar la incidencia" icono="bi-check2-circle">
            <form method="POST" action="{{ route('enlaces.incidencias.cerrar', $i) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="cerrada_at">Resuelta el</label>
                    <input type="datetime-local" name="cerrada_at" id="cerrada_at" class="form-control form-control-sm @error('cerrada_at') is-invalid @enderror"
                           value="{{ old('cerrada_at', $ahoraLocal) }}" required>
                    @error('cerrada_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label class="form-label small mb-1" for="solucion">Solución que dio Entel</label>
                    <input type="text" name="solucion" id="solucion" class="form-control form-control-sm" maxlength="5000"
                           value="{{ old('solucion') }}" placeholder="Ej.: reconfiguran parámetros en antena, queda estable">
                </div>
                <div class="col-12">
                    <button class="btn btn-success btn-sm"><i class="bi bi-check-lg me-1"></i>Cerrar incidencia</button>
                </div>
            </form>
        </x-panel>
        @endif

        <x-panel titulo="Seguimiento" icono="bi-clock-history">
            <x-linea-tiempo :eventos="$eventos" vacio="Sin movimientos registrados." />
            <form method="POST" action="{{ route('enlaces.incidencias.seguimiento', $i) }}" class="d-flex gap-2 mt-3">
                @csrf
                <input type="text" name="texto" class="form-control form-control-sm @error('texto') is-invalid @enderror" maxlength="5000" required
                       placeholder="Anotar una llamada o novedad (ej.: Entel indica visita técnica mañana)">
                <button class="btn btn-outline-primary btn-sm text-nowrap"><i class="bi bi-plus-lg me-1"></i>Anotar</button>
            </form>
            @if(!$abierta)
                <form method="POST" action="{{ route('enlaces.incidencias.reabrir', $i) }}" class="mt-2"
                      onsubmit="return confirm('¿Reabrir esta incidencia?')">
                    @csrf
                    <button class="btn btn-link btn-sm p-0"><i class="bi bi-arrow-counterclockwise me-1"></i>Reabrir (la falla volvió)</button>
                </form>
            @endif
        </x-panel>

        <x-panel titulo="Otras incidencias de {{ $s->nombre ?? 'este servicio' }}" icono="bi-list-ul">
            <x-slot:acciones>
                <a href="{{ route('enlaces.incidencias.index', ['servicio' => $i->enlace_servicio_id]) }}" class="small text-decoration-none">Ver las {{ $totalServicio }}</a>
            </x-slot:acciones>
            @if($otras->isEmpty())
                <x-vacio icono="bi-check2-circle">Es la primera incidencia registrada de este servicio.</x-vacio>
            @else
                <ul class="ei-otras">
                    @foreach($otras as $o)
                        <li>
                            <a href="{{ route('enlaces.incidencias.show', $o) }}" class="f text-decoration-none">{{ $o->abierta_at ? $o->abierta_at->format('d-m-Y') : 'Sin fecha' }}</a>
                            @include('enlaces.incidencias._categoria', ['cat' => $o->categoria])
                            <span class="m">{{ $o->motivo ?? $o->solucion }}</span>
                            @if($o->estado === 'abierta')<span class="ei-est ei-est-abierta">Abierta</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-panel>
    </div>
</div>
@include('enlaces._info')
@endsection
