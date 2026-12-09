{{-- Formulario del servicio contratado (crear y editar). --}}
@php $s = $servicio; @endphp

<div class="row">
    <div class="col-md-7 mb-3">
        <label for="nombre" class="form-label">Nombre / sector</label>
        <input type="text" name="nombre" id="nombre" class="form-control @error('nombre') is-invalid @enderror" maxlength="120" required
               value="{{ old('nombre', $s->nombre) }}" placeholder="Ej.: Nueva Esperanza">
        @error('nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-5 mb-3">
        <label for="codigo_servicio" class="form-label">Código de servicio</label>
        <input type="text" name="codigo_servicio" id="codigo_servicio" class="form-control font-monospace" maxlength="40"
               value="{{ old('codigo_servicio', $s->codigo_servicio) }}" placeholder="El que se le dicta a Entel">
        <div class="form-text">Puede repetirse: la trama y el Trunk IP comparten el de Santa Ines.</div>
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="compania_id" class="form-label">Proveedor</label>
        <select name="compania_id" id="compania_id" class="form-select">
            <option value="">— Sin especificar —</option>
            @foreach($companias as $c)
                <option value="{{ $c->id }}" @selected((string) old('compania_id', $s->compania_id) === (string) $c->id)>{{ $c->nombre }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4 mb-3">
        <label for="tipo" class="form-label">Tipo</label>
        <input type="text" name="tipo" id="tipo" class="form-control" maxlength="40" list="es-tipos"
               value="{{ old('tipo', $s->tipo) }}" placeholder="ACCE MPGD, Internet…">
        <datalist id="es-tipos">
            @foreach(\App\Models\EnlaceServicio::TIPOS_SUGERIDOS as $t)<option value="{{ $t }}">@endforeach
        </datalist>
    </div>
    <div class="col-md-2 mb-3">
        <label for="velocidad" class="form-label">Velocidad</label>
        <input type="text" name="velocidad" id="velocidad" class="form-control" maxlength="20"
               value="{{ old('velocidad', $s->velocidad) }}" placeholder="10M">
    </div>
    <div class="col-md-2 mb-3">
        <label for="otc" class="form-label">OTC</label>
        <input type="text" name="otc" id="otc" class="form-control font-monospace" maxlength="40" value="{{ old('otc', $s->otc) }}">
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="sitio_id" class="form-label">Ficha de sitio <span class="text-muted fw-normal">(opcional)</span></label>
        <select name="sitio_id" id="sitio_id" class="form-select">
            <option value="">— Sin ficha —</option>
            @foreach($sitios as $si)
                <option value="{{ $si->id }}" @selected((string) old('sitio_id', $s->sitio_id) === (string) $si->id)>{{ $si->nombre }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6 mb-3">
        <label for="host_checkmk" class="form-label">Host en CheckMK <span class="text-muted fw-normal">(opcional)</span></label>
        <input type="text" name="host_checkmk" id="host_checkmk" class="form-control font-monospace" maxlength="120"
               value="{{ old('host_checkmk', $s->host_checkmk) }}" placeholder="Ej.: 36.NVAESPERANZA_VPN">
        <div class="form-text">Servirá para avisar cuando el enlace caiga.</div>
    </div>
</div>

<div class="mb-3">
    <label for="notas" class="form-label">Notas</label>
    <textarea name="notas" id="notas" class="form-control" rows="3">{{ old('notas', $s->notas) }}</textarea>
</div>

<div class="form-check form-switch mb-3">
    <input type="hidden" name="activo" value="0">
    <input class="form-check-input" type="checkbox" role="switch" name="activo" id="activo" value="1" @checked(old('activo', $s->activo))>
    <label class="form-check-label" for="activo">Activo <span class="text-muted">(los inactivos no se ofrecen al registrar una incidencia)</span></label>
</div>
