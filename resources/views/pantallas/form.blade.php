@extends('layouts.app')

@section('content')
@php
    $p = $pantalla;
    $destino = old('destino', $p->destino);
@endphp
<div class="container-fluid vti-page">
    <x-encabezado :titulo="$p->exists ? 'Editar pantalla · ' . $p->nombre : 'Nueva pantalla'" icono="bi-cast" :ancho="760">
        @if($p->exists)<a href="{{ route('pantallas.instalacion', $p) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-download me-1"></i>Instalación</a>@endif
        <a href="{{ route('pantallas.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>
    <div style="max-width:760px;margin:0 auto">
        <x-panel>
            <form action="{{ $p->exists ? route('pantallas.update', $p) : route('pantallas.store') }}" method="POST">
                @csrf
                @if($p->exists) @method('PUT') @endif

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="nombre" class="form-label">Nombre</label>
                        <input type="text" name="nombre" id="nombre" class="form-control @error('nombre') is-invalid @enderror" maxlength="120" required
                               value="{{ old('nombre', $p->nombre) }}" placeholder="Ej.: Pantalla sala TI">
                        @error('nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="lugar" class="form-label">Lugar <span class="text-muted fw-normal">(opcional)</span></label>
                        <input type="text" name="lugar" id="lugar" class="form-control" maxlength="160" value="{{ old('lugar', $p->lugar) }}" placeholder="Ej.: Planta Rapel, oficina TI">
                    </div>
                </div>

                <div class="mb-3">
                    <label for="destino" class="form-label">Qué muestra</label>
                    <select name="destino" id="destino" class="form-select @error('destino') is-invalid @enderror">
                        @foreach(\App\Models\Pantalla::DESTINOS as $clave => $d)
                            <option value="{{ $clave }}" @selected($destino === $clave)>{{ $d['texto'] }}@if($clave !== 'url') (VTI, sin usuario)@endif</option>
                        @endforeach
                    </select>
                    @error('destino')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @unless($hayTv)<div class="form-text">Los muros de VTI necesitan el token del modo TV, que se genera en Mapa de red.</div>@endunless
                </div>

                <div class="mb-3" id="pn-url" @if($destino !== 'url') hidden @endif>
                    <label for="url" class="form-label">Dirección</label>
                    <input type="url" name="url" id="url" class="form-control @error('url') is-invalid @enderror" maxlength="2000"
                           value="{{ old('url', $p->url) }}" placeholder="https://…" @if($destino !== 'url') disabled @else required @endif>
                    @error('url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Si la web pide usuario, hay que iniciar sesión una vez en el equipo. Cuando la sesión venza, aquí aparecerá «Muestra otra página».</div>
                </div>

                <div class="mb-3">
                    <label for="host_checkmk" class="form-label">Host en CheckMK <span class="text-muted fw-normal">(opcional)</span></label>
                    <input type="text" name="host_checkmk" id="host_checkmk" class="form-control font-monospace" maxlength="120" list="pn-hosts" autocomplete="off"
                           value="{{ old('host_checkmk', $p->host_checkmk) }}" placeholder="Escribe para buscar">
                    <datalist id="pn-hosts">
                        @foreach($hosts ?? [] as $h => $info)<option value="{{ $h }}">{{ $info['address'] }}</option>@endforeach
                    </datalist>
                    <div class="form-text">
                        @if($hosts === null) CheckMK no responde: escribe el nombre exacto del host.
                        @else Agrégalo antes en CheckMK. Con esto VTI distingue un equipo apagado de una falla del agente, y la campana avisa si se cae.
                        @endif
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button class="btn btn-success" type="submit"><i class="bi bi-check-lg me-1"></i>{{ $p->exists ? 'Guardar' : 'Crear y ver cómo instalarla' }}</button>
                    <a href="{{ route('pantallas.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>
        </x-panel>
    </div>
</div>
<script>
document.getElementById('destino').addEventListener('change', e => {
    const otra = e.target.value === 'url', campo = document.getElementById('url');
    document.getElementById('pn-url').hidden = !otra;
    campo.disabled = !otra;
    campo.required = otra;
    if (otra) campo.focus();
});
</script>
@endsection
