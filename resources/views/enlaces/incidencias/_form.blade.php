{{-- Formulario de la incidencia (registrar y editar). --}}
@php
    $i = $incidencia;
    $zona = \App\Support\ZonaHoraria::actual();
    $local = fn ($f) => $f ? $f->copy()->setTimezone($zona)->format('Y-m-d\TH:i') : '';
    $aperturaDef = $i->exists ? $local($i->abierta_at) : now($zona)->format('Y-m-d\TH:i');
    // Al editar, el servicio actual aunque esté inactivo.
    if ($i->exists && $i->servicio && !$servicios->contains('id', $i->enlace_servicio_id)) $servicios = $servicios->push($i->servicio);
    // El código de cada servicio, para mostrarlo al elegirlo (es lo que se le dicta a Entel).
    $datosServicios = $servicios->mapWithKeys(fn ($s) => [$s->id => [
        'codigo' => $s->codigo_servicio, 'otc' => $s->otc, 'tipo' => trim(($s->tipo ?? '') . ' ' . ($s->velocidad ?? '')),
    ]])->all();
@endphp
<style>
    .ei-codigo { display:none; align-items:center; gap:.6rem; margin-top:.45rem; padding:.45rem .7rem; border-radius:8px;
        background:var(--vti-marca-suave, #e6f2ef); border:1px solid var(--vti-marca-borde, #b7dcd3); font-size:.85rem; }
    .ei-codigo.visible { display:flex; flex-wrap:wrap; }
    .ei-codigo b { font-family:var(--bs-font-monospace); font-size:1.05rem; letter-spacing:.02em; color:var(--vti-tinta, #0f172a); }
    .ei-codigo small { color:var(--vti-suave, #64748b); }
</style>

<div class="row">
    <div class="col-md-7 mb-3">
        <label for="enlace_servicio_id" class="form-label">Servicio afectado</label>
        <select name="enlace_servicio_id" id="enlace_servicio_id" class="form-select @error('enlace_servicio_id') is-invalid @enderror" required>
            <option value="">— Elige el servicio —</option>
            @foreach($servicios as $s)
                <option value="{{ $s->id }}" @selected((string) old('enlace_servicio_id', $i->enlace_servicio_id) === (string) $s->id)>{{ $s->etiqueta }}</option>
            @endforeach
        </select>
        @error('enlace_servicio_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="ei-codigo" id="ei-codigo">
            <span>Código de servicio</span><b id="ei-codigo-n"></b>
            <button type="button" class="btn btn-sm btn-outline-secondary py-0" id="ei-copiar" title="Copiar"><i class="bi bi-clipboard"></i></button>
            <small id="ei-codigo-extra"></small>
        </div>
    </div>
    <div class="col-md-5 mb-3">
        <label for="abierta_at" class="form-label">Reportada el</label>
        <input type="datetime-local" name="abierta_at" id="abierta_at" class="form-control @error('abierta_at') is-invalid @enderror"
               value="{{ old('abierta_at', $aperturaDef) }}" @required(!$i->exists || $i->abierta_at)>
        @error('abierta_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($i->exists && $i->hora_desconocida)<div class="form-text">El registro original no tenía hora.</div>@endif
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="numero_ticket" class="form-label">N° de incidencia (ticket)</label>
        <input type="text" name="numero_ticket" id="numero_ticket" class="form-control font-monospace" maxlength="40"
               value="{{ old('numero_ticket', $i->numero_ticket) }}" placeholder="El que entrega Entel">
    </div>
    <div class="col-md-4 mb-3">
        <label for="categoria" class="form-label">Categoría</label>
        <select name="categoria" id="categoria" class="form-select @error('categoria') is-invalid @enderror" required>
            <option value="">— Elige —</option>
            @foreach(\App\Models\EnlaceIncidencia::CATEGORIAS as $k => $c)
                <option value="{{ $k }}" @selected(old('categoria', $i->categoria) === $k)>{{ $c['texto'] }}</option>
            @endforeach
        </select>
        @error('categoria')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 mb-3">
        <label for="reportado_por_id" class="form-label">Reportó</label>
        <select name="reportado_por_id" id="reportado_por_id" class="form-select">
            <option value="">— {{ $i->reportado_por_texto ?: 'Sin especificar' }} —</option>
            @foreach($usuarios as $u)
                <option value="{{ $u->id }}" @selected((string) old('reportado_por_id', $i->reportado_por_id) === (string) $u->id)>{{ $u->name }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="mb-3">
    <label for="motivo" class="form-label">Motivo</label>
    <input type="text" name="motivo" id="motivo" class="form-control" maxlength="255" list="ei-motivos"
           value="{{ old('motivo', $i->motivo) }}" placeholder="Qué se le reportó a Entel">
    <datalist id="ei-motivos">
        @foreach(\App\Models\EnlaceIncidencia::MOTIVOS_SUGERIDOS as $m)<option value="{{ $m }}">@endforeach
    </datalist>
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="tecnico_proveedor" class="form-label">Ejecutivo de Entel que atendió</label>
        <input type="text" name="tecnico_proveedor" id="tecnico_proveedor" class="form-control" maxlength="80" list="ei-tecnicos"
               value="{{ old('tecnico_proveedor', $i->tecnico_proveedor) }}">
        <datalist id="ei-tecnicos">
            @foreach($tecnicos as $t)<option value="{{ $t }}">@endforeach
        </datalist>
    </div>
    <div class="col-md-6 mb-3">
        <label for="tecnico_terreno" class="form-label">Técnico en terreno <span class="text-muted fw-normal">(si Entel envió uno)</span></label>
        <input type="text" name="tecnico_terreno" id="tecnico_terreno" class="form-control" maxlength="80"
               value="{{ old('tecnico_terreno', $i->tecnico_terreno) }}">
    </div>
</div>

@if($i->exists && $i->estado === 'cerrada')
<div class="row">
    <div class="col-md-5 mb-3">
        <label for="cerrada_at" class="form-label">Cerrada el</label>
        <input type="datetime-local" name="cerrada_at" id="cerrada_at" class="form-control @error('cerrada_at') is-invalid @enderror"
               value="{{ old('cerrada_at', $local($i->cerrada_at)) }}" required>
        @error('cerrada_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($i->cierre_hora_desconocida)<div class="form-text">El registro original no tenía hora de cierre.</div>@endif
    </div>
    <div class="col-md-7 mb-3">
        <label for="solucion" class="form-label">Solución / observación</label>
        <textarea name="solucion" id="solucion" class="form-control" rows="2">{{ old('solucion', $i->solucion) }}</textarea>
    </div>
</div>
@endif

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
    // Buscador en el servicio: por nombre o por código. Si la librería no
    // carga, queda el select normal.
    (() => {
        const sel = document.getElementById('enlace_servicio_id');
        if (!sel || !window.TomSelect) return;
        try {
            new TomSelect(sel, {
                placeholder: 'Buscar por nombre o código de servicio…',
                allowEmptyOption: false,
                maxOptions: null,
            });
        } catch (e) { /* queda el select normal */ }
    })();
</script>
@endpush

<script>
    (() => {
        const datos = @json($datosServicios);
        const sel = document.getElementById('enlace_servicio_id');
        const caja = document.getElementById('ei-codigo');
        const num = document.getElementById('ei-codigo-n');
        const extra = document.getElementById('ei-codigo-extra');
        function pintar() {
            const d = datos[sel.value];
            caja.classList.toggle('visible', !!(d && d.codigo));
            if (!d) return;
            num.textContent = d.codigo || '';
            extra.textContent = [d.tipo, d.otc ? 'OTC ' + d.otc : ''].filter(Boolean).join(' · ');
        }
        sel.addEventListener('change', pintar);
        pintar();
        document.getElementById('ei-copiar').addEventListener('click', async (e) => {
            try { await navigator.clipboard.writeText(num.textContent); e.currentTarget.innerHTML = '<i class="bi bi-check2"></i>'; } catch (err) {}
        });
    })();
</script>
