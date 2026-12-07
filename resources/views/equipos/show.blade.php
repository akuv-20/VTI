@extends('layouts.app')

@section('content')
<div class="container-fluid vti-page">

    <x-encabezado titulo="Equipo" icono="bi-phone-fill" :ancho="800">
        <x-slot:insignias>
            <span @class(['badge ms-2', 'bg-primary' => $equipo->propiedad === 'Empresa', 'bg-secondary' => $equipo->propiedad !== 'Empresa'])
                  style="font-size:.65rem;vertical-align:middle">{{ $equipo->propiedad === 'Empresa' ? 'Empresa' : 'Personal' }}</span>
        </x-slot:insignias>
        @if(auth()->user()->tieneAcceso('actas_entrega_telefono.index'))
            @include('equipos._btn_acta', ['equipo' => $equipo])
        @endif
        <a href="{{ route('equipos.edit', $equipo) }}" class="btn btn-warning btn-sm"><i class="bi bi-pencil-fill me-1"></i>Editar</a>
        <a href="{{ route('equipos.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>

    <div style="max-width:800px;margin-left:auto;margin-right:auto">
        <x-panel titulo="Datos del equipo" icono="bi-info-circle">
            <x-datos>
                <x-dato etiqueta="Modelo">{{ $equipo->modelo_completo }}</x-dato>
                <x-dato etiqueta="IMEI" mono>{{ $equipo->imei }}</x-dato>
                <x-dato etiqueta="Propiedad">{{ $equipo->propiedad }}</x-dato>
                <x-dato etiqueta="Estado">{{ $equipo->estado }}</x-dato>
                <x-dato etiqueta="MAC WiFi" mono>{{ $equipo->mac_wifi }}</x-dato>
                <x-dato etiqueta="Reserva DHCP">
                    @if($equipo->mac_wifi)
                        @if($equipo->reservaDhcp)
                            <span class="badge bg-success"><i class="bi bi-check-lg me-1"></i>{{ $equipo->reservaDhcp->ip }}</span>
                        @else
                            <span class="badge bg-warning text-dark">Sin Reserva</span>
                        @endif
                    @endif
                </x-dato>
                <x-dato etiqueta="Usuario">@if($equipo->usuario)<a href="{{ route('usuarios_telefonicos.show', $equipo->usuario) }}" class="text-decoration-none">{{ $equipo->usuario->nombre }}</a>@endif</x-dato>
                <x-dato etiqueta="Ubicación">{{ $equipo->ubicacion->nombre ?? '' }}</x-dato>
                <x-dato etiqueta="Línea asociada">
                    @if($equipo->lineaTelefonica)
                        <a href="{{ route('lineas_telefonicas.show', $equipo->lineaTelefonica->id) }}"
                           class="font-monospace text-decoration-none">{{ $equipo->lineaTelefonica->linea }}</a>
                        <span class="text-muted">({{ $equipo->lineaTelefonica->emisor->nombre ?? '—' }})</span>
                    @else
                        <span class="badge bg-light text-muted border">Sin línea</span>
                    @endif
                </x-dato>
                @if($equipo->observacion)
                    <x-dato etiqueta="Observación" ancho="completo">{{ $equipo->observacion }}</x-dato>
                @endif
            </x-datos>
        </x-panel>
    </div>
</div>

@if(auth()->user()->tieneAcceso('actas_entrega_telefono.index'))
    @include('equipos._acta_modal')
@endif
@endsection
