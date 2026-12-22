@extends('layouts.app')

@section('content')
<div class="container-fluid vti-page">

    <div class="vti-page-header">
        <h4>
            <i class="bi bi-file-earmark-text-fill me-2"></i>Actas de Entrega — Teléfonos
        </h4>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" id="btnImprimirActas" disabled>
                <i class="bi bi-printer-fill me-1"></i>Imprimir marcadas<span></span>
            </button>
            <a href="{{ route('actas_entrega_telefono.lote') }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-files me-1"></i>Varias para una persona
            </a>
            <button type="button" class="btn btn-success btn-sm" id="btnGenerarActa">
                <i class="bi bi-plus-circle-fill me-1"></i>Generar Acta de Entrega
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body p-0">
            @if($actas->isEmpty())
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-file-earmark-x" style="font-size:2rem"></i>
                    <div class="mt-2">No hay actas registradas.</div>
                </div>
            @else
                <div class="vti-table-wrapper m-0 shadow-none rounded-0">
                    <table class="vti-table">
                        <thead>
                            <tr>
                                <th style="width:32px"><input type="checkbox" class="form-check-input" id="marcarActas" aria-label="Marcar todas"></th>
                                <th>#</th>
                                <th>Fecha Emisión</th>
                                <th>N° Teléfono</th>
                                <th>Receptor</th>
                                <th>Zona</th>
                                <th>Compañía</th>
                                <th>Equipo</th>
                                <th>Impreso por</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($actas as $acta)
                            <tr>
                                <td><input type="checkbox" class="form-check-input marca-acta" value="{{ $acta->id }}" aria-label="Marcar acta {{ $acta->id }}"></td>
                                <td class="text-muted" style="font-size:.78rem">{{ $acta->id }}</td>
                                <td>{{ $acta->fecha_emision->format('d/m/Y') }}</td>
                                <td class="fw-semibold font-monospace">{{ $acta->numero_telefono }}</td>
                                <td>{{ $acta->nombre_receptor ?? '—' }}</td>
                                <td>{{ $acta->zona ?? '—' }}</td>
                                <td>{{ $acta->compania ?? '—' }}</td>
                                <td>
                                    @if($acta->marca || $acta->modelo)
                                        {{ $acta->marca }} {{ $acta->modelo }}
                                    @else
                                        —
                                    @endif
                                    @if($acta->imei_equipo)
                                        <div class="text-muted font-monospace" style="font-size:.74rem">{{ $acta->imei_equipo }}</div>
                                    @endif
                                </td>
                                <td style="font-size:.82rem">{{ $acta->impreso_por ?? '—' }}</td>
                                <td class="text-end">
                                    <div class="d-flex gap-1 justify-content-end">
                                        <a href="{{ route('actas_entrega_telefono.imprimir', $acta) }}"
                                           class="btn btn-outline-primary btn-sm" target="_blank" title="Reimprimir">
                                            <i class="bi bi-printer-fill"></i>
                                        </a>
                                        @if($acta->bloqueadaParaEdicion())
                                        <button type="button" class="btn btn-outline-secondary btn-sm" disabled
                                                title="Bloqueada: emitida hace más de 2 días">
                                            <i class="bi bi-lock-fill"></i>
                                        </button>
                                        @else
                                        <a href="{{ route('actas_entrega_telefono.edit', $acta) }}"
                                           class="btn btn-outline-warning btn-sm" title="Editar">
                                            <i class="bi bi-pencil-fill"></i>
                                        </a>
                                        @endif
                                        @can('admin')
                                        <form method="POST"
                                              action="{{ route('actas_entrega_telefono.destroy', $acta) }}"
                                              onsubmit="return confirm('¿Eliminar esta acta?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-outline-danger btn-sm">
                                                <i class="bi bi-trash-fill"></i>
                                            </button>
                                        </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3">
                    {{ $actas->links() }}
                </div>
            @endif
        </div>
    </div>
</div>

@include('actas_entrega_telefono._modal_generar', [
    'tipo'        => 'entrega',
    'titulo'      => 'Generar Acta de Entrega',
    'buscarUrl'   => route('actas_entrega_telefono.buscar_lineas'),
    'storeBase'   => route('actas_entrega_telefono.store', ['linea' => '__ID__']),
    'btnClass'    => 'btn-success',
    'textClass'   => 'text-success',
    'icono'       => 'bi bi-file-earmark-text-fill',
    'condDefault' => 'Nuevo',
    'accLabel'    => 'Accesorios',
])
@endsection

@push('scripts')
<script>
// Imprimir varias actas ya generadas, una por hoja.
(function () {
    const url    = @json(route('actas_entrega_telefono.imprimir_varias'));
    const boton  = document.getElementById('btnImprimirActas');
    const todas  = document.getElementById('marcarActas');
    const marcas = [...document.querySelectorAll('.marca-acta')];
    const ids    = () => marcas.filter(m => m.checked).map(m => m.value);

    function actualizar() {
        const n = ids().length;
        boton.disabled = !n;
        boton.querySelector('span').textContent = n ? ` (${n})` : '';
        if (todas) { todas.checked = n > 0 && n === marcas.length; todas.indeterminate = n > 0 && n < marcas.length; }
    }
    todas?.addEventListener('change', () => { marcas.forEach(m => m.checked = todas.checked); actualizar(); });
    marcas.forEach(m => m.addEventListener('change', actualizar));
    boton.addEventListener('click', () => window.open(url + '?ids=' + ids().join(','), '_blank'));
    actualizar();
})();
</script>
@endpush
