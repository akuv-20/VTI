@extends('layouts.app')

@section('content')
<style>
    .pn-sub { display:block; font-size:.74rem; color:var(--vti-suave, #64748b); overflow-wrap:anywhere; }
    .pn-web { max-width:340px; overflow-wrap:anywhere; }
    .pn-fondo { display:flex; flex-wrap:wrap; gap:1.25rem; align-items:flex-start; }
    .pn-fondo-img { width:256px; max-width:100%; aspect-ratio:16/9; object-fit:cover; border-radius:10px; border:1px solid var(--vti-borde, #e2e8f0);
        background:var(--vti-fondo, #f1f5f9); color:var(--vti-suave, #64748b); display:grid; place-items:center; font-size:.8rem; }
    .pn-fondo-datos { flex:1 1 320px; min-width:0; }
    .pn-cargando { padding:2.5rem 1rem; text-align:center; color:var(--vti-suave, #64748b); }
</style>
<div class="container-fluid vti-page">
    <x-encabezado titulo="Pantallas" icono="bi-cast">
        <a href="{{ route('pantallas.create') }}" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Nueva pantalla</a>
    </x-encabezado>

    @if($hay)
        <div id="pn-lista" data-url="{{ route('pantallas.lista') }}">
            <div data-vti-carga="{{ route('pantallas.lista') }}">
                <div class="pn-cargando"><span class="spinner-border spinner-border-sm me-2"></span>Consultando el estado de las pantallas…</div>
            </div>
        </div>
    @else
        <x-panel>
            <x-vacio icono="bi-cast">Todavía no hay pantallas. Crea la primera y VTI te da el comando para instalarla en el equipo.</x-vacio>
        </x-panel>
    @endif

    <x-panel titulo="Fondo de escritorio" icono="bi-image" class="mt-4">
        <div class="pn-fondo">
            @if($fondo)
                <img class="pn-fondo-img" src="{{ route('pantallas.fondo.ver', ['v' => substr($fondo['archivo'], 0, 12)]) }}" alt="Fondo actual">
            @else
                <div class="pn-fondo-img">Sin fondo propio</div>
            @endif
            <div class="pn-fondo-datos">
                <p class="mb-2">Es lo que se ve en todos los equipos al encender, antes de que abra la web. Lo pone el instalador y, si lo cambias aquí, los equipos encendidos lo toman solos en menos de un minuto.</p>
                <form method="POST" action="{{ route('pantallas.fondo.subir') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
                    @csrf
                    <input type="file" name="fondo" accept="image/jpeg,image/png" required aria-label="Imagen del fondo"
                           class="form-control form-control-sm @error('fondo') is-invalid @enderror" style="max-width:340px">
                    <button class="btn btn-success btn-sm"><i class="bi bi-upload me-1"></i>{{ $fondo ? 'Cambiar' : 'Subir' }}</button>
                    @if($fondo)
                        <button class="btn btn-outline-danger btn-sm" form="pn-quitar"><i class="bi bi-x-lg me-1"></i>Quitar</button>
                    @endif
                </form>
                @error('fondo')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                <small class="text-muted d-block mt-1">JPG o PNG de hasta 10 MB; lo ideal es 1920×1080.</small>
                @if($sinFondo->isNotEmpty())
                    <small class="d-block mt-2"><i class="bi bi-arrow-up-circle me-1"></i>Tienen un agente anterior y no toman el fondo hasta reinstalarlo: {{ $sinFondo->join(', ', ' y ') }}.</small>
                @endif
            </div>
        </div>
        @if($fondo)
            <form method="POST" action="{{ route('pantallas.fondo.quitar') }}" id="pn-quitar"
                  onsubmit="return confirm('¿Quitar el fondo? Los equipos vuelven al de Ubuntu.')">@csrf @method('DELETE')</form>
        @endif
    </x-panel>
</div>

@if($hay)
<script>
// Se refresca sola cada 15 s mientras la página esté a la vista.
(() => {
    const zona = document.getElementById('pn-lista');
    const refrescar = async () => {
        if (document.hidden) return;
        try {
            const r = await fetch(zona.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } });
            if (r.ok && !r.redirected) zona.innerHTML = await r.text();
        } catch { /* sin red: queda lo último que se vio */ }
    };
    setInterval(refrescar, 15000);
    document.addEventListener('visibilitychange', refrescar);
})();
</script>
@endif
@endsection
