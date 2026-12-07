{{-- Tarjeta con cabecera: el bloque básico de las fichas y del inicio.
     <x-panel titulo="Datos del equipo" icono="bi-info-circle"> … </x-panel>
     Slot opcional «acciones» a la derecha de la cabecera; :relleno="false" para tablas a lo ancho. --}}
@props(['titulo' => null, 'icono' => null, 'relleno' => true])
<section {{ $attributes->class('vx-panel') }}>
    @if($titulo || isset($acciones))
        <header class="vx-panel-cab">
            <h6>@if($icono)<i class="bi {{ $icono }}"></i>@endif{{ $titulo }}</h6>
            @isset($acciones)<div class="vx-panel-acc">{{ $acciones }}</div>@endisset
        </header>
    @endif
    <div @class(['vx-panel-cuerpo', 'p-0' => !$relleno])>{{ $slot }}</div>
</section>
