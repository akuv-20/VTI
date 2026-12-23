@extends('layouts.app')

@section('content')
<style>
    .pn-sub { display:block; font-size:.74rem; color:var(--vti-suave, #64748b); overflow-wrap:anywhere; }
    .pn-web { max-width:340px; overflow-wrap:anywhere; }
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
