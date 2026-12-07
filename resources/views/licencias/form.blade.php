@extends('layouts.app')

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
@endpush

@section('content')
<style>
    .lf-card { border:0; border-radius:.75rem; box-shadow:0 1px 3px rgba(15,23,42,.08); }
    .lf-card .card-header { background:var(--vti-superficie, #fff); font-weight:600; border-bottom:1px solid #eef2f7; padding:.6rem 1rem; }
    .lf-dur .btn { min-width:4.5rem; }
    .lf-vence { font-size:.82rem; color:var(--vti-texto, #475569); }
    .lf-ayuda { font-size:.75rem; color:var(--vti-suave, #64748b); }
    .lf-op { font-size:.75rem; color:var(--vti-suave, #64748b); }
</style>

@php
    $editando = $l && $l['id'];
    $v = fn(string $campo, $defecto = null) => old($campo, $l[$campo] ?? $defecto);

    // Valor actual de cada catálogo: id existente, o «nuevo:Nombre» si vino de un envío con error.
    $prodValor  = old('producto', $l['producto_id'] ?? null);
    $prodNombre = old('producto_nombre', $l['producto'] ?? null);
    $fabValor   = old('fabricante', $l['fabricante_id'] ?? null);
    $tipoValor  = old('tipo', $l['tipo_id'] ?? null);
    $provValor  = old('proveedor', $l['proveedor_id'] ?? null);
    $ubicValor  = old('ubicacion', $l['ubicacion_id'] ?? null);
    $perpetua   = (bool) old('perpetua', $l ? ($l['vence'] === null && $editando) : false);

    $opcion = function ($lista, $valor) {
        // Un «nuevo:X» que no está en la lista se agrega para no perderlo al volver con errores.
        if ($valor && !is_numeric($valor) && !array_key_exists($valor, $lista)) {
            $lista[$valor] = preg_replace('/^nuevo:/', '', $valor);
        }
        return $lista;
    };
    $fabricantes = $opcion($fabricantes, $fabValor);
    $tipos       = $opcion($tipos, $tipoValor);
    $proveedores = $opcion($proveedores, $provValor);
@endphp

<div class="container-fluid vti-page">
    <div class="vti-page-header mb-3">
        <h4 class="mb-0">
            <i class="bi bi-key-fill me-2 text-primary"></i>
            @if($editando) Editar licencia @elseif(!empty($l['renueva'])) Renovar licencia @else Nueva licencia @endif
        </h4>
        <small class="text-muted">
            @if(!empty($l['renueva']))
                Se crea una licencia nueva para el período siguiente; la #{{ $l['renueva'] }} queda como histórico.
            @else
                Se guarda en el GLPI de Unifrutti a tu nombre. Lo que no exista (producto, fabricante, proveedor, tipo) se crea en GLPI.
            @endif
        </small>
    </div>

    <form method="POST" enctype="multipart/form-data"
          action="{{ $editando ? route('licencias.update', $l['id']) : route('licencias.store') }}">
        @csrf
        @if($editando) @method('PUT') @endif
        <input type="hidden" name="producto_nombre" id="lf-producto-nombre" value="{{ $prodNombre }}">

        <div class="row g-3">
            <div class="col-xl-8">
                {{-- ── Qué es ── --}}
                <div class="card lf-card mb-3">
                    <div class="card-header"><i class="bi bi-box-seam me-1 text-primary"></i>Licencia</div>
                    <div class="card-body row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="lf-producto">Producto <span class="text-danger">*</span></label>
                            <select name="producto" id="lf-producto" required>
                                @if($prodValor)
                                    <option value="{{ $prodValor }}" selected>{{ $prodNombre ?? $prodValor }}</option>
                                @endif
                            </select>
                            <div class="lf-ayuda mt-1">Ej.: FortiGate 100F, Bitdefender GravityZone. Escribe para buscar o crear.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="lf-fabricante">Fabricante</label>
                            <select name="fabricante" id="lf-fabricante">
                                <option value=""></option>
                                @foreach($fabricantes as $id => $nombre)
                                    <option value="{{ $id }}" @selected((string) $fabValor === (string) $id)>{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold" for="lf-nombre">Nombre de la licencia <span class="text-danger">*</span></label>
                            <input type="text" name="nombre" id="lf-nombre" class="form-control" required maxlength="255"
                                   value="{{ $v('nombre') }}" placeholder="Ej.: FortiGuard UTP 3 años — Datacenter Santiago">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold" for="lf-cantidad">Cantidad <span class="text-danger">*</span></label>
                            <input type="number" name="cantidad" id="lf-cantidad" class="form-control" required min="1"
                                   value="{{ $v('cantidad', 1) }}">
                            <div class="lf-ayuda mt-1">Equipos, puestos o usuarios que cubre.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold" for="lf-tipo">Tipo</label>
                            <select name="tipo" id="lf-tipo">
                                <option value=""></option>
                                @foreach($tipos as $id => $nombre)
                                    <option value="{{ $id }}" @selected((string) $tipoValor === (string) $id)>{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold" for="lf-serial">Clave / serial</label>
                            <input type="text" name="serial" id="lf-serial" class="form-control" maxlength="255" value="{{ $v('serial') }}" autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold" for="lf-contrato">N.º de contrato o registro</label>
                            <input type="text" name="contrato" id="lf-contrato" class="form-control" maxlength="255" value="{{ $v('contrato') }}">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold" for="lf-ubicacion">Ubicación</label>
                            <select name="ubicacion" id="lf-ubicacion">
                                <option value=""></option>
                                @foreach($ubicaciones as $id => $ruta)
                                    <option value="{{ $id }}" @selected((string) $ubicValor === (string) $id)>{{ $ruta }}</option>
                                @endforeach
                            </select>
                            <div class="lf-ayuda mt-1">Planta, campo u oficina donde se usa. Las ubicaciones se administran en GLPI.</div>
                        </div>
                    </div>
                </div>

                {{-- ── Período ── --}}
                <div class="card lf-card mb-3">
                    <div class="card-header"><i class="bi bi-calendar-range me-1 text-primary"></i>Vigencia</div>
                    <div class="card-body row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold" for="lf-inicio">Inicio</label>
                            <input type="date" name="inicio" id="lf-inicio" class="form-control" value="{{ $v('inicio') }}">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold d-block">Duración</label>
                            <div class="btn-group btn-group-sm lf-dur" role="group">
                                @foreach([12 => '1 año', 24 => '2 años', 36 => '3 años', 60 => '5 años'] as $m => $txt)
                                    <button type="button" class="btn btn-outline-primary" data-meses="{{ $m }}">{{ $txt }}</button>
                                @endforeach
                            </div>
                            <div class="form-check form-check-inline ms-3">
                                <input class="form-check-input" type="checkbox" name="perpetua" value="1" id="lf-perpetua" @checked($perpetua)>
                                <label class="form-check-label small" for="lf-perpetua">Sin vencimiento</label>
                            </div>
                        </div>
                        <div class="col-md-4" id="lf-caja-vence">
                            <label class="form-label small fw-semibold" for="lf-vence">Vencimiento <span class="text-danger">*</span></label>
                            <input type="date" name="vence" id="lf-vence" class="form-control" value="{{ $v('vence') }}">
                        </div>
                        <div class="col-md-8">
                            <div class="lf-vence" id="lf-resumen"></div>
                        </div>
                    </div>
                </div>

                {{-- ── Compra ── --}}
                <div class="card lf-card mb-3">
                    <div class="card-header"><i class="bi bi-receipt me-1 text-primary"></i>Compra <span class="lf-op fw-normal">· opcional</span></div>
                    <div class="card-body row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="lf-proveedor">Proveedor</label>
                            <select name="proveedor" id="lf-proveedor">
                                <option value=""></option>
                                @foreach($proveedores as $id => $nombre)
                                    <option value="{{ $id }}" @selected((string) $provValor === (string) $id)>{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="lf-compra">Fecha de compra</label>
                            <input type="date" name="compra" id="lf-compra" class="form-control" value="{{ $v('compra') }}">
                            <div class="lf-ayuda mt-1">Si la dejas vacía, se usa el inicio.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="lf-costo">Costo</label>
                            <input type="number" name="costo" id="lf-costo" class="form-control" min="0" step="0.01" value="{{ $v('costo') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="lf-orden">Orden de compra</label>
                            <input type="text" name="orden" id="lf-orden" class="form-control" maxlength="255" value="{{ $v('orden') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="lf-factura">Factura</label>
                            <input type="text" name="factura" id="lf-factura" class="form-control" maxlength="255" value="{{ $v('factura') }}">
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card lf-card mb-3">
                    <div class="card-header"><i class="bi bi-paperclip me-1 text-primary"></i>Documento</div>
                    <div class="card-body">
                        <input type="file" name="documento" class="form-control" accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.txt,.zip">
                        <div class="lf-ayuda mt-2">Certificado, factura o correo de activación (hasta 15 MB). Queda adjunto a la licencia en GLPI.
                            @if($editando && $l['n_documentos']) Ya tiene {{ $l['n_documentos'] }}; este se suma. @endif
                        </div>
                    </div>
                </div>
                <div class="card lf-card mb-3">
                    <div class="card-header"><i class="bi bi-chat-left-text me-1 text-primary"></i>Notas</div>
                    <div class="card-body">
                        <textarea name="comentario" class="form-control" rows="6" maxlength="5000"
                                  placeholder="Qué cubre, dónde está instalada, contacto del proveedor…">{{ $v('comentario') }}</textarea>
                    </div>
                </div>
                <div class="d-grid gap-2">
                    <button class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>{{ $editando ? 'Guardar cambios' : 'Registrar en GLPI' }}</button>
                    <a href="{{ $editando ? route('licencias.show', $l['id']) : route('licencias.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
(() => {
    const crear = input => ({ value: 'nuevo:' + input.trim(), text: input.trim() });
    const textoCrear = { option_create: (d, esc) => `<div class="create">Crear <strong>${esc(d.input)}</strong></div>`,
                         no_results: () => '<div class="no-results">Sin resultados</div>' };

    const fab  = new TomSelect('#lf-fabricante', { create: crear, allowEmptyOption: true, placeholder: 'Buscar o crear', render: textoCrear });
    new TomSelect('#lf-tipo',      { create: crear, allowEmptyOption: true, placeholder: 'Elegir o crear', render: textoCrear });
    new TomSelect('#lf-proveedor', { create: crear, allowEmptyOption: true, placeholder: 'Buscar o crear', render: textoCrear });
    new TomSelect('#lf-ubicacion', { allowEmptyOption: true, placeholder: 'Buscar ubicación', maxOptions: null,
                                     render: { no_results: textoCrear.no_results } });

    const nombre = document.getElementById('lf-nombre');
    const prodNombre = document.getElementById('lf-producto-nombre');

    new TomSelect('#lf-producto', {
        create: crear,
        valueField: 'value', labelField: 'text', searchField: ['text', 'fabricante'],
        placeholder: 'Buscar o crear producto',
        loadThrottle: 250,
        shouldLoad: q => q.length >= 2,
        load(q, listo) {
            fetch(@json(route('licencias.productos')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
                .then(r => r.json())
                .then(lista => listo(lista.map(p => ({ value: String(p.id), text: p.nombre, fabricante: p.fabricante,
                                                        fabricante_id: p.fabricante_id, licencias: p.licencias }))))
                .catch(() => listo());
        },
        render: {
            ...textoCrear,
            option: (d, esc) => `<div>${esc(d.text)}
                ${d.fabricante ? `<small class="text-muted ms-1">${esc(d.fabricante)}</small>` : ''}
                ${d.licencias ? `<span class="badge text-bg-light border ms-1">${d.licencias} lic.</span>` : ''}</div>`,
        },
        onChange(valor) {
            const op = this.options[valor];
            prodNombre.value = op ? op.text : '';
            if (!op) return;
            // Al elegir un producto existente se completa el fabricante si falta.
            if (op.fabricante_id && !fab.getValue()) fab.setValue(String(op.fabricante_id));
            if (!nombre.value.trim()) nombre.value = op.text;
        },
    });

    // ── Vigencia: el vencimiento se calcula desde el inicio y la duración ──
    const inicio = document.getElementById('lf-inicio');
    const vence  = document.getElementById('lf-vence');
    const perp   = document.getElementById('lf-perpetua');
    const caja   = document.getElementById('lf-caja-vence');
    const resumen = document.getElementById('lf-resumen');
    const botones = [...document.querySelectorAll('[data-meses]')];

    const leer = s => { const [a, m, d] = s.split('-').map(Number); return new Date(a, m - 1, d); };
    const iso  = f => `${f.getFullYear()}-${String(f.getMonth() + 1).padStart(2, '0')}-${String(f.getDate()).padStart(2, '0')}`;
    const fmt  = f => f.toLocaleDateString('es-CL', { day: 'numeric', month: 'long', year: 'numeric' });

    function sumarMeses(f, n) {
        const r = new Date(f.getFullYear(), f.getMonth() + n, 1);
        r.setDate(Math.min(f.getDate(), new Date(r.getFullYear(), r.getMonth() + 1, 0).getDate()));
        return r;
    }
    function mesesEntre(a, b) {
        return (b.getFullYear() - a.getFullYear()) * 12 + (b.getMonth() - a.getMonth()) + (b.getDate() - a.getDate()) / 30;
    }

    function pintar() {
        caja.hidden = perp.checked;
        vence.required = !perp.checked;
        botones.forEach(b => b.disabled = perp.checked);
        if (perp.checked) { resumen.innerHTML = '<i class="bi bi-infinity me-1"></i>Licencia sin vencimiento.'; marcar(null); return; }
        if (!vence.value) { resumen.textContent = inicio.value ? 'Elige una duración o indica el vencimiento.' : ''; marcar(null); return; }

        const fv = leer(vence.value);
        const dias = Math.round((fv - new Date(new Date().toDateString())) / 864e5);
        let txt = `Vence el <strong>${fmt(fv)}</strong>`;
        if (inicio.value) {
            const m = Math.round(mesesEntre(leer(inicio.value), fv));
            txt += ` · ${m % 12 === 0 ? (m / 12) + (m === 12 ? ' año' : ' años') : m + ' meses'}`;
            marcar(m);
        } else marcar(null);
        txt += dias < 0 ? ` · <span class="text-danger">venció hace ${-dias} días</span>` : ` · quedan ${dias} días`;
        resumen.innerHTML = '<i class="bi bi-calendar-check me-1"></i>' + txt;
    }
    function marcar(m) { botones.forEach(b => b.classList.toggle('active', Number(b.dataset.meses) === m)); }

    botones.forEach(b => b.addEventListener('click', () => {
        if (!inicio.value) inicio.value = iso(new Date());
        vence.value = iso(sumarMeses(leer(inicio.value), Number(b.dataset.meses)));
        pintar();
    }));
    inicio.addEventListener('change', () => {
        // Si había una duración marcada, el vencimiento la sigue.
        const activa = botones.find(b => b.classList.contains('active'));
        if (activa && inicio.value) vence.value = iso(sumarMeses(leer(inicio.value), Number(activa.dataset.meses)));
        pintar();
    });
    vence.addEventListener('change', pintar);
    perp.addEventListener('change', pintar);
    pintar();
})();
</script>
@endpush
@endsection
