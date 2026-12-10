@extends('layouts.app')

@section('content')
<div class="container-fluid vti-page">
    <x-encabezado titulo="Registrar incidencia" icono="bi-exclamation-triangle" :ancho="900">
        @include('enlaces._info_boton')
        <a href="{{ route('enlaces.incidencias.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>
    <div style="max-width:900px;margin:0 auto">
        <x-panel>
            <form action="{{ route('enlaces.incidencias.store') }}" method="POST">
                @csrf
                @include('enlaces.incidencias._form')
                <div class="d-flex gap-2">
                    <button class="btn btn-success" type="submit"><i class="bi bi-check-lg me-1"></i>Registrar</button>
                    <a href="{{ route('enlaces.incidencias.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>
        </x-panel>
    </div>
</div>
@include('enlaces._info')
@endsection
