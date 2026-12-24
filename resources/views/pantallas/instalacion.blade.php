@extends('layouts.app')

@section('content')
@php
    $ssh = [
        ['En el equipo, instala el servidor:', 'sudo apt update && sudo apt install -y openssh-server'],
        ['Déjalo activo, también al encender:', 'sudo systemctl enable --now ssh'],
        ['Si el cortafuegos de Ubuntu está activo, permite la conexión:', 'sudo ufw allow OpenSSH'],
        ['Mira la IP del equipo:', 'hostname -I'],
        ['Desde tu PC, conéctate con tu usuario y esa IP:', 'ssh tu_usuario@IP_DEL_EQUIPO'],
    ];
@endphp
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
                            <code>{{ $comando }}</code>
                            <button type="button" class="btn btn-outline-primary btn-sm" data-pn-copiar><i class="bi bi-clipboard me-1"></i>Copiar</button>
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
                <li>Pone el fondo de escritorio que hayas subido en Pantallas: se ve al encender, antes de que abra la web.</li>
                <li>Instala el agente, que consulta a VTI cada 30 segundos. VTI no entra al equipo ni le envía comandos.</li>
            </ul>
            <p class="small text-muted mt-3 mb-0">Para entrar a repararlo: <kbd>Ctrl</kbd>+<kbd>Alt</kbd>+<kbd>F3</kbd> y tu usuario administrador. Lo que hace el agente se ve con <code>journalctl -t vti-pantalla</code>.</p>
        </x-panel>

        {{-- Solo un recordatorio para quien administra el equipo: VTI no usa SSH. --}}
        <x-panel titulo="Recordatorio: entrar por SSH (opcional)" icono="bi-terminal-plus">
            <p class="mb-3">Sirve para reparar el equipo desde tu puesto, sin ir hasta la TV. VTI no lo usa ni lo necesita.</p>
            <ol class="pn-pasos">
                @foreach($ssh as [$texto, $orden])
                    <li>
                        {{ $texto }}
                        <div class="pn-cmd">
                            <code>{{ $orden }}</code>
                            <button type="button" class="btn btn-outline-primary btn-sm" data-pn-copiar><i class="bi bi-clipboard me-1"></i>Copiar</button>
                        </div>
                    </li>
                @endforeach
            </ol>
            <p class="small text-muted mb-0">Entra con tu usuario administrador: «pantalla» no tiene contraseña y no puede entrar por SSH. Quien tenga esa contraseña y llegue al equipo por la red también podrá entrar, así que usa una segura.</p>
        </x-panel>
    </div>
</div>
<script>
document.querySelectorAll('[data-pn-copiar]').forEach(boton => boton.addEventListener('click', async () => {
    const orden = boton.previousElementSibling;
    try {
        await navigator.clipboard.writeText(orden.textContent);
        boton.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copiado';
    } catch {
        getSelection().selectAllChildren(orden);
    }
}));
</script>
@endsection
