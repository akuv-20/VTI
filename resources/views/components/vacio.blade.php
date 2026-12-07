{{-- Estado vacío: <x-vacio icono="bi-inbox">Sin historial de cambios aún.</x-vacio> --}}
@props(['icono' => 'bi-inbox'])
<div {{ $attributes->class('vx-vacio') }}><i class="bi {{ $icono }}"></i><span>{{ $slot }}</span></div>
