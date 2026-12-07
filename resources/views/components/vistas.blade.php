{{-- Vistas guardadas de un listado: atajos con nombre a una combinación de
     filtros, de cada usuario. <x-vistas ruta="lineas_telefonicas.index" />
     Va dentro de la zona de la tabla viva para que la vista activa se
     marque sola al cambiar los filtros. El guardado y el borrado los hace el
     script «Tablas vivas» del layout. --}}
@props(['ruta'])
@php
    $vistas = \App\Models\VistaGuardada::where('user_id', auth()->id())->where('ruta', $ruta)->orderBy('nombre')->get();
    // La consulta actual, normalizada igual que al guardar, para marcar la activa.
    $q = request()->query();
    unset($q['page']);
    $q = array_filter($q, fn($v) => $v !== '' && $v !== null);
    ksort($q);
    $actual = http_build_query($q);
@endphp
<div class="vx-vistas" data-vti-vistas data-ruta="{{ $ruta }}"
     data-guardar="{{ route('vistas_guardadas.store') }}" data-borrar="{{ route('vistas_guardadas.destroy', '__ID__') }}">
    <span class="vx-vistas-tit"><i class="bi bi-bookmark-star"></i>Vistas</span>
    <a href="{{ route($ruta) }}" @class(['vx-vista', 'activa' => $actual === '']) data-vti-vivo-enlace>Todo</a>
    @foreach($vistas as $v)
        <span @class(['vx-vista', 'activa' => $actual === $v->consulta])>
            <a href="{{ $v->url() }}" data-vti-vivo-enlace>{{ $v->nombre }}</a>
            <button type="button" class="vx-vista-x" data-borrar-vista="{{ $v->id }}" title="Borrar la vista «{{ $v->nombre }}»" aria-label="Borrar la vista {{ $v->nombre }}"><i class="bi bi-x"></i></button>
        </span>
    @endforeach
    @if($actual !== '' && !$vistas->contains('consulta', $actual))
        <button type="button" class="vx-vista vx-vista-nueva" data-guardar-vista><i class="bi bi-plus-lg"></i>Guardar estos filtros</button>
    @endif
</div>
