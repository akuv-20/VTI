{{-- Bloque diferido de la ficha 360°: cuentas de AD con un nombre parecido, para vincular con un clic. --}}
<div>
    @if(!$d['ok'])
        <div class="small text-muted"><i class="bi bi-plug me-1"></i>No se pudo buscar en AD.</div>
    @elseif(!$d['lista'])
        <div class="small text-muted"><i class="bi bi-search me-1"></i>No hay cuentas de AD con el nombre «{{ $persona->nombre }}». Escribe su correo arriba.</div>
    @else
        <div class="small fw-semibold mb-2" style="color:var(--vti-suave)"><i class="bi bi-magic me-1"></i>¿Es alguna de estas cuentas?</div>
        <ul class="vx-filas pf-sug">
            @foreach($d['lista'] as $s)
            <li>
                <span class="vx-f-ico" style="--k:{{ $s['deshabilitada'] ? '#94a3b8' : 'var(--vti-marca)' }}"><i class="bi bi-person"></i></span>
                <span class="vx-f-tx">
                    <span class="vx-f-tit">{{ $s['nombre'] }} <span class="font-monospace fw-normal" style="font-size:.78rem">({{ $s['sam'] }})</span></span>
                    <span class="vx-f-det">
                        {{ $s['dominio'] }}@if($s['correo']) · {{ $s['correo'] }}@endif @if($s['departamento']) · {{ $s['departamento'] }}@endif
                        @if($s['deshabilitada']) · <b>deshabilitada</b>@endif
                    </span>
                </span>
                <form method="POST" action="{{ route('usuarios_telefonicos.vincular', $persona) }}">
                    @csrf
                    {{-- Se guarda el correo, que sobrevive a la unificación de dominios; la
                         cuenta fija solo si no tiene correo. --}}
                    @if($s['correo'])
                        <input type="hidden" name="correo" value="{{ $s['correo'] }}">
                    @else
                        <input type="hidden" name="ad_sam" value="{{ $s['sam'] }}">
                        <input type="hidden" name="ad_conexion" value="{{ $s['conexion'] }}">
                    @endif
                    <button class="btn btn-sm btn-outline-primary py-0">Vincular</button>
                </form>
            </li>
            @endforeach
        </ul>
    @endif
</div>
