{{-- Cabecera de página: título con ícono a la izquierda y acciones a la derecha.
     <x-encabezado titulo="Equipos" icono="bi-phone-fill" :ancho="800"> …botones… </x-encabezado> --}}
@props(['titulo', 'icono' => null, 'ancho' => null])
<div {{ $attributes->class('vti-page-header')->merge($ancho ? ['style' => "max-width:{$ancho}px;margin-left:auto;margin-right:auto"] : []) }}>
    <h4>
        @if($icono)<i class="bi {{ $icono }} me-2"></i>@endif{{ $titulo }}
        @isset($insignias) {{ $insignias }} @endisset
    </h4>
    @if(trim($slot) !== '')
        <div class="d-flex flex-wrap gap-2">{{ $slot }}</div>
    @endif
</div>
