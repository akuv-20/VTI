@extends('layouts.app')

@section('content')
<style>
    .pn-cmd { display:flex; gap:.5rem; align-items:stretch; margin:.5rem 0; }
    .pn-cmd code { flex:1; min-width:0; overflow-wrap:anywhere; font-size:.95rem; padding:.7rem .9rem; border-radius:10px;
        background:var(--vti-fondo, #f1f5f9); color:var(--vti-tinta, #1e293b); border:1px solid var(--vti-borde, #e2e8f0); }
    .pn-pasos { margin:0; padding-left:1.2rem; }
    .pn-pasos > li { margin-bottom:.9rem; }
</style>
<div class="container-fluid vti-page">
    <x-encabezado titulo="Instalar · {{ $pantalla->nombre }}" icono="bi-download" :ancho="760">
        <a href="{{ route('pantallas.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Pantallas</a>
    </x-encabezado>
    <div style="max-width:760px;margin:0 auto">
        @if($pantalla->token_hash)
            <div class="alert alert-info small">Esta pantalla ya está instalada. Repite la instalación solo para actualizar el agente o cambiar de equipo: el anterior dejará de recibir cambios.</div>
        @endif

        @if(preg_match('~(^localhost|\.test|\.localhost)$~', request()->getHost()) || str_starts_with(request()->getHost(), '127.'))
            <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>Estás en el VTI de desarrollo ({{ request()->getHost() }}): el equipo no puede llegar a esa dirección. Genera el comando desde el VTI del servidor.</div>
        @endif

        <x-panel titulo="En el equipo" icono="bi-terminal">
            <ol class="pn-pasos">
                <li>Instala <strong>Ubuntu Desktop</strong> con un usuario administrador tuyo y conéctalo a la red.</li>
                <li>
                    Abre un terminal con ese usuario y ejecuta:
                    @if($comando)
                        <div class="pn-cmd">
                            <code id="pn-comando">{{ $comando }}</code>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="pn-copiar"><i class="bi bi-clipboard me-1"></i>Copiar</button>
                        </div>
                        <small class="text-muted">El código sirve una sola vez y vence en 24 horas. Si sales de esta página, tendrás que generar otro.</small>
                    @else
                        <form method="POST" action="{{ route('pantallas.codigo', $pantalla) }}" class="my-2">
                            @csrf
                            <button class="btn btn-success btn-sm"><i class="bi bi-key me-1"></i>Generar el comando</button>
                        </form>
                    @endif
                </li>
                <li>Reinícialo. Debe entrar solo y abrir la web; en un minuto aparece aquí como «Mostrando».</li>
                <li>En la BIOS, activa el encendido automático: al volver la corriente (<em>Restore on AC Power Loss</em>) o a una hora fija.</li>
            </ol>
        </x-panel>

        <x-panel titulo="Qué cambia en el equipo" icono="bi-info-circle">
            <ul class="mb-0">
                <li>Instala Google Chrome desde el sitio de Google, así que necesita internet durante la instalación.</li>
                <li>Crea el usuario «pantalla», sin contraseña ni permisos de administrador, e inicia sesión solo con él.</li>
                <li>Desactiva la suspensión, el bloqueo de pantalla y los avisos emergentes.</li>
                <li>Instala el agente, que consulta a VTI cada 30 segundos. VTI no entra al equipo ni le envía comandos.</li>
            </ul>
            <p class="small text-muted mt-3 mb-0">Para entrar a repararlo: <kbd>Ctrl</kbd>+<kbd>Alt</kbd>+<kbd>F3</kbd> y tu usuario administrador. Lo que hace el agente se ve con <code>journalctl -t vti-pantalla</code>.</p>
        </x-panel>
    </div>
</div>
@if($comando)
<script>
document.getElementById('pn-copiar').addEventListener('click', async e => {
    const boton = e.currentTarget;
    try {
        await navigator.clipboard.writeText(document.getElementById('pn-comando').textContent);
        boton.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copiado';
    } catch {
        getSelection().selectAllChildren(document.getElementById('pn-comando'));
    }
});
</script>
@endif
@endsection
