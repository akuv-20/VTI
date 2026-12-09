@extends('layouts.app')

@section('content')
<div class="container-fluid vti-page">
    <x-encabezado titulo="Editar servicio · {{ $servicio->nombre }}" icono="bi-hdd-network" :ancho="860">
        <a href="{{ route('enlaces.incidencias.index', ['servicio' => $servicio->id]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-list-ul me-1"></i>Sus incidencias</a>
        <a href="{{ route('enlaces.servicios.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>
    <div style="max-width:860px;margin:0 auto">
        <x-panel>
            <form action="{{ route('enlaces.servicios.update', $servicio) }}" method="POST">
                @csrf @method('PUT')
                @include('enlaces.servicios._form')
                <div class="d-flex gap-2">
                    <button class="btn btn-success" type="submit"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                    <a href="{{ route('enlaces.servicios.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>
        </x-panel>
    </div>
</div>
@endsection
