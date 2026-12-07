{{-- Línea de tiempo de las fichas 360°: lo que le pasó a una persona o a un sitio.
     :eventos = lista de ['fecha' => Carbon, 'titulo', 'detalle' => ?, 'icono' => 'bi-…', 'tono' => neutro|exito|aviso|peligro|info, 'url' => ?]
     Se ordena aquí (lo más nuevo arriba) y se agrupa por día; :max recorta y ofrece «ver todo». --}}
@props(['eventos' => [], 'max' => 12, 'vacio' => 'Sin movimientos registrados.'])
@php
    $lista = collect($eventos)->filter(fn($e) => !empty($e['fecha']))->sortByDesc(fn($e) => $e['fecha']->timestamp)->values();
    $hoy = now(\App\Support\ZonaHoraria::actual())->startOfDay();
    $dia = function ($f) use ($hoy) {
        $d = $f->copy()->startOfDay();
        if ($d->equalTo($hoy)) return 'Hoy';
        if ($d->equalTo($hoy->copy()->subDay())) return 'Ayer';
        return ucfirst($f->locale('es')->isoFormat($f->year === $hoy->year ? 'ddd D [de] MMMM' : 'D [de] MMMM YYYY'));
    };
    $id = 'vxlt' . substr(md5(uniqid('', true)), 0, 6);
@endphp
@if($lista->isEmpty())
    <x-vacio icono="bi-clock-history">{{ $vacio }}</x-vacio>
@else
<ol {{ $attributes->class('vx-lt') }} id="{{ $id }}">
    @php $ultimoDia = null; @endphp
    @foreach($lista as $i => $e)
        @php $etiquetaDia = $dia($e['fecha']); @endphp
        @if($etiquetaDia !== $ultimoDia)
            <li class="vx-lt-dia" @if($i >= $max) hidden data-vx-lt-extra @endif>{{ $etiquetaDia }}</li>
            @php $ultimoDia = $etiquetaDia; @endphp
        @endif
        <li class="vx-lt-ev vx-lt-{{ $e['tono'] ?? 'neutro' }}" @if($i >= $max) hidden data-vx-lt-extra @endif>
            <span class="vx-lt-ico"><i class="bi {{ $e['icono'] ?? 'bi-dot' }}"></i></span>
            <div class="vx-lt-txt">
                @if(!empty($e['url']))
                    <a href="{{ $e['url'] }}" class="vx-lt-tit" @if(str_starts_with($e['url'], 'http') && !str_starts_with($e['url'], url('/'))) target="_blank" rel="noopener" @endif>{{ $e['titulo'] }}</a>
                @else
                    <span class="vx-lt-tit">{{ $e['titulo'] }}</span>
                @endif
                @if(!empty($e['detalle']))<span class="vx-lt-det">{{ $e['detalle'] }}</span>@endif
            </div>
            <time class="vx-lt-hora" datetime="{{ $e['fecha']->toIso8601String() }}" title="{{ $e['fecha']->format('d-m-Y H:i') }}">
                {{ ($e['solo_fecha'] ?? false) ? '' : $e['fecha']->format('H:i') }}
            </time>
        </li>
    @endforeach
</ol>
@if($lista->count() > $max)
    <button type="button" class="vx-lt-mas" onclick="document.querySelectorAll('#{{ $id }} [data-vx-lt-extra]').forEach(e => e.hidden = false); this.remove();">
        Ver los {{ $lista->count() - $max }} anteriores
    </button>
@endif
@endif
