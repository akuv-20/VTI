{{-- Insignia de la categoría: @include('enlaces.incidencias._categoria', ['cat' => $i->categoria]) --}}
@php $info = \App\Models\EnlaceIncidencia::CATEGORIAS[$cat ?? ''] ?? null; @endphp
@if($info)
    <span class="ei-cat ei-cat-{{ $info['tono'] }}"><i class="bi {{ $info['icono'] }}"></i>{{ $info['texto'] }}</span>
@else
    <span class="ei-cat ei-cat-gris">Sin categoría</span>
@endif
