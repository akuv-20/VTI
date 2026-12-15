{{--
    Filtro de dominio del inventario único: el más importante, va primero y
    grande. El elegido se recuerda por usuario (BaseController::filtroDominio).

    Espera:
      $ruta           — nombre de la ruta a la que apuntan los botones
      $dominioSel     — '' (todos), clave de dominio o 'sin'
      $conteosDominio — clave => cantidad ('' = todos, 'sin' = sin dominio)
      $conservar      — (opcional) parámetros de la URL que se mantienen al cambiar
--}}
@once
@push('styles')
<style>
/* invf- : filtro de dominio */
.invf { display:flex; flex-wrap:wrap; gap:.5rem; margin-bottom:1rem; }
.invf a {
    display:flex; align-items:center; gap:.6rem; text-decoration:none;
    padding:.55rem 1rem; border-radius:12px; min-width:150px;
    border:2px solid var(--vti-borde, #e2e8f0); background:var(--vti-superficie, #fff);
    color:var(--vti-tinta, #1e293b); transition:border-color .12s, box-shadow .12s;
}
.invf a:hover { border-color:#94a3b8; color:var(--vti-tinta, #1e293b); }
.invf a.on { border-color:var(--invf-c); box-shadow:0 0 0 3px color-mix(in srgb, var(--invf-c) 18%, transparent); }
.invf .ic {
    width:34px; height:34px; border-radius:9px; display:grid; place-items:center; flex-shrink:0;
    background:color-mix(in srgb, var(--invf-c) 14%, transparent); color:var(--invf-c); font-size:1.05rem;
}
.invf .t { line-height:1.15; }
.invf .t b { display:block; font-size:.88rem; }
.invf .t small { color:var(--vti-suave, #64748b); font-size:.72rem; }
.invf .n { margin-left:auto; font-weight:800; font-size:1.1rem; color:var(--invf-c); }
</style>
@endpush
@endonce

@php
    $conservar = $conservar ?? [];
    $opciones  = [['', 'Todos', 'Todos los dominios', 'bi-collection', '#00695a']];
    foreach (\App\Services\DominioInventario::permitidos() as $d) {
        $opciones[] = [$d->clave, $d->label(), $d->dominio(), $d->icono(), $d->color()];
    }
    // «Sin dominio» solo si hay alguno (Linux, macOS, etiquetado, otros dominios).
    if (($conteosDominio['sin'] ?? 0) > 0 || $dominioSel === 'sin') {
        $opciones[] = ['sin', 'Sin dominio', 'Otro o ninguno', 'bi-question-diamond', '#64748b'];
    }
@endphp

<nav class="invf" aria-label="Filtrar por dominio">
    @foreach($opciones as [$clave, $titulo, $sub, $icono, $color])
        <a href="{{ route($ruta, array_merge($conservar, ['dominio' => $clave])) }}"
           class="{{ $dominioSel === $clave ? 'on' : '' }}" style="--invf-c:{{ $color }}"
           @if($dominioSel === $clave) aria-current="true" @endif>
            <span class="ic"><i class="bi {{ $icono }}"></i></span>
            <span class="t"><b>{{ $titulo }}</b><small>{{ $sub }}</small></span>
            <span class="n">{{ number_format($conteosDominio[$clave] ?? 0) }}</span>
        </a>
    @endforeach
</nav>
