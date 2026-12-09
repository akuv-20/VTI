@extends('layouts.app')

@section('content')
<div class="container-fluid vti-page">
    <x-encabezado titulo="Editar incidencia" icono="bi-exclamation-triangle" :ancho="900">
        <a href="{{ route('enlaces.incidencias.show', $incidencia) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>
    <div style="max-width:900px;margin:0 auto">
        <x-panel>
            <form action="{{ route('enlaces.incidencias.update', $incidencia) }}" method="POST">
                @csrf @method('PUT')
                @include('enlaces.incidencias._form')
                <div class="d-flex gap-2">
                    <button class="btn btn-success" type="submit"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                    <a href="{{ route('enlaces.incidencias.show', $incidencia) }}" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>
        </x-panel>
        @can('admin')
        <form method="POST" action="{{ route('enlaces.incidencias.destroy', $incidencia) }}" class="text-end mt-2"
              onsubmit="return confirm('¿Eliminar esta incidencia y su seguimiento? No se puede deshacer.')">
            @csrf @method('DELETE')
            <button class="btn btn-link btn-sm text-danger"><i class="bi bi-trash me-1"></i>Eliminar incidencia</button>
        </form>
        @endcan
    </div>
</div>
@endsection
