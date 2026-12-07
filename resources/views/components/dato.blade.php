{{-- Un par etiqueta / valor dentro de <x-datos>. Sin contenido muestra «—».
     <x-dato etiqueta="IMEI" mono>{{ $equipo->imei }}</x-dato>
     ancho: "completo" ocupa la fila entera (observaciones y textos largos). --}}
@props(['etiqueta', 'mono' => false, 'ancho' => null])
<div {{ $attributes->class(['vx-dato', 'vx-dato-completo' => $ancho === 'completo']) }}>
    <dt>{{ $etiqueta }}</dt>
    <dd @class(['font-monospace' => $mono])>@if(trim($slot) !== ''){{ $slot }}@else<span class="vx-nada">—</span>@endif</dd>
</div>
