{{-- Bloque diferido de la ficha 360°: su cuenta de Active Directory (EstadoCuentaAd). --}}
@php
    $tono = ['ok' => 'exito', 'aviso' => 'aviso', 'problema' => 'peligro'];
@endphp
<x-panel titulo="Active Directory" icono="bi-diagram-3">
    @if(!empty($d['url']))
        <x-slot:acciones><a href="{{ $d['url'] }}" class="btn btn-sm btn-outline-secondary py-0">Abrir en AD <i class="bi bi-box-arrow-up-right ms-1"></i></a></x-slot:acciones>
    @endif

    @if(!$d['ok'])
        <x-vacio icono="bi-plug">No se pudo consultar AD: {{ \Illuminate\Support\Str::limit($d['error'] ?? '', 120) }}</x-vacio>
    @elseif(!$d['cuenta'])
        <x-vacio icono="bi-person-dash">No se encontró una cuenta de AD con el correo {{ $persona->correo }}. Indícala a mano en «Cambiar vínculo».</x-vacio>
    @elseif(!($d['encontrado'] ?? false))
        <x-vacio icono="bi-person-x">La cuenta «{{ $d['cuenta']['sam'] }}» ya no existe en {{ $d['dominio'] }}.</x-vacio>
    @else
        @php $r = $d['resumen']; @endphp
        <div class="d-flex align-items-start gap-2 mb-3">
            <span class="vx-chip vx-chip-{{ $tono[$r['nivel']] ?? 'info' }}" style="font-size:.78rem">
                <i class="bi {{ $r['nivel'] === 'ok' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' }}"></i>{{ $r['titulo'] }}
            </span>
        </div>
        <p class="small text-muted mb-3">{{ $r['detalle'] }}</p>
        <x-datos>
            <x-dato etiqueta="Usuario" mono>{{ $d['usuario']['sam'] }}</x-dato>
            <x-dato etiqueta="Dominio">{{ $d['dominio'] }}</x-dato>
            <x-dato etiqueta="Correo">{{ $d['usuario']['mail'] }}</x-dato>
            <x-dato etiqueta="Cargo">{{ $d['usuario']['cargo'] }}</x-dato>
            <x-dato etiqueta="Área">{{ $d['usuario']['departamento'] }}</x-dato>
            <x-dato etiqueta="Teléfono">{{ $d['usuario']['telefono'] }}</x-dato>
            @foreach(['Último inicio de sesión', 'Contraseña cambiada', 'Contraseña caduca', 'Cuenta creada'] as $k)
                @isset($d['datos'][$k])<x-dato :etiqueta="$k">{{ $d['datos'][$k] }}</x-dato>@endisset
            @endforeach
        </x-datos>
    @endif
</x-panel>
