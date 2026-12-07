{{-- Cifra destacada: <x-kpi etiqueta="Activas" :valor="$n" tono="exito" icono="bi-check2" href="…" detalle="de 300" />
     tono: neutro | exito | aviso | peligro | info. Con href, toda la tarjeta es un enlace. --}}
@props(['etiqueta', 'valor', 'tono' => 'neutro', 'icono' => null, 'href' => null, 'detalle' => null])
@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class(['vx-kpi', "vx-kpi-{$tono}"]) }}>
    @if($icono)<span class="vx-kpi-ico"><i class="bi {{ $icono }}"></i></span>@endif
    <span class="vx-kpi-txt">
        <span class="vx-kpi-n">{{ $valor }}</span>
        <span class="vx-kpi-l">{{ $etiqueta }}@if($detalle) <small>· {{ $detalle }}</small>@endif</span>
    </span>
</{{ $tag }}>
