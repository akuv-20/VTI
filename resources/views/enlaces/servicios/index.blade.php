@extends('layouts.app')

@section('content')
<style>
    .es-cod { font-family:var(--bs-font-monospace); font-size:.82rem; color:var(--vti-texto, #334155); }
    .es-sub { display:block; font-size:.72rem; color:var(--vti-suave, #64748b); }
    .es-n { font-variant-numeric:tabular-nums; font-weight:600; }
    .es-abiertas { display:inline-block; margin-left:.35rem; padding:0 .4rem; border-radius:999px; font-size:.68rem; font-weight:700;
        background:var(--vti-p-rojo, #fee2e2); color:var(--vti-p-rojo-tx, #b91c1c); }
    .es-inactivo td { opacity:.55; }
</style>
<div class="container-fluid vti-page">

    <x-encabezado titulo="Servicios contratados" icono="bi-hdd-network">
        <a href="{{ route('enlaces.servicios.create') }}" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Nuevo servicio</a>
    </x-encabezado>

    <form action="{{ route('enlaces.servicios.index') }}" method="GET" class="mb-3 d-flex flex-wrap gap-2 align-items-center" data-vti-vivo>
        <input type="text" name="buscar" class="form-control form-control-sm" style="max-width:340px"
               placeholder="Nombre, código de servicio, OTC, tipo…" value="{{ request('buscar') }}">
        <div class="btn-group btn-group-sm" role="group">
            @foreach(['si' => 'Activos', 'no' => 'Inactivos', 'todos' => 'Todos'] as $v => $t)
                <input type="radio" class="btn-check" name="activo" id="act_{{ $v }}" value="{{ $v }}" {{ $activo === $v ? 'checked' : '' }} onchange="this.form.requestSubmit()">
                <label class="btn btn-outline-secondary fw-semibold" for="act_{{ $v }}">{{ $t }}</label>
            @endforeach
        </div>
        <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button>
    </form>

    <div class="vti-table-wrapper">
        <table class="vti-table">
            <thead>
                <tr>
                    <th>Servicio</th>
                    <th>Código de servicio</th>
                    <th>Tipo · velocidad</th>
                    <th>Proveedor</th>
                    <th>OTC</th>
                    <th>Sitio</th>
                    <th class="text-end">Incidencias</th>
                    <th class="text-end">{{ now(\App\Support\ZonaHoraria::actual())->year }}</th>
                    <th>Última</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse($servicios as $s)
                <tr @class(['es-inactivo' => !$s->activo])>
                    <td class="fw-semibold">
                        {{ $s->nombre }}
                        @if(!$s->activo)<span class="badge bg-secondary ms-1">Inactivo</span>@endif
                    </td>
                    <td class="es-cod">{{ $s->codigo_servicio ?? '—' }}</td>
                    <td>{{ $s->tipo ?? '—' }}@if($s->velocidad)<span class="es-sub">{{ $s->velocidad }}</span>@endif</td>
                    <td>{{ $s->compania->nombre ?? '—' }}</td>
                    <td class="es-cod">{{ $s->otc ?? '—' }}</td>
                    <td>
                        @if($s->sitio)
                            <a href="{{ route('admin.sitios.resumen', $s->sitio) }}" class="text-decoration-none" data-vti-panel>{{ $s->sitio->nombre }}</a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('enlaces.incidencias.index', ['servicio' => $s->id]) }}" class="es-n text-decoration-none">{{ $s->incidencias_count }}</a>
                        @if($s->incidencias_abiertas)<span class="es-abiertas" title="Abiertas">{{ $s->incidencias_abiertas }}</span>@endif
                    </td>
                    <td class="text-end es-n">{{ $s->incidencias_anio ?: '—' }}</td>
                    <td class="text-nowrap">
                        @if($s->ultima_at)
                            @php $ult = \Carbon\Carbon::parse($s->ultima_at, 'UTC')->setTimezone(\App\Support\ZonaHoraria::actual()); @endphp
                            <span title="{{ $ult->format('d-m-Y H:i') }}">{{ $ult->format('d-m-Y') }}</span>
                            <span class="es-sub">{{ $ult->locale('es')->diffForHumans() }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        <div class="vti-actions">
                            <a href="{{ route('enlaces.incidencias.create', ['servicio' => $s->id]) }}" class="vti-btn-view" title="Registrar incidencia"><i class="bi bi-plus-circle-fill"></i></a>
                            <a href="{{ route('enlaces.servicios.edit', $s) }}" class="vti-btn-edit" title="Editar"><i class="bi bi-pencil-fill"></i></a>
                            @if(!$s->incidencias_count)
                            <form method="POST" action="{{ route('enlaces.servicios.destroy', $s) }}" class="d-inline"
                                  onsubmit="return confirm('¿Eliminar el servicio {{ addslashes($s->nombre) }}?')">
                                @csrf @method('DELETE')
                                <button class="vti-btn-delete" title="Eliminar"><i class="bi bi-trash-fill"></i></button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr class="vti-empty"><td colspan="10">No hay servicios que coincidan con el filtro.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="vti-footer">
        <span>{{ $servicios->count() }} servicio(s)</span>
    </div>
</div>
@endsection
