@extends('layouts.app')

@php
    $columnas = [
        'imei'     => ['IMEI', 'font-monospace', '15 dígitos', 132],
        'mac'      => ['MAC WiFi', 'font-monospace', 'aa-bb-cc-dd-ee-ff', 146],
        'numero'   => ['N° teléfono', 'font-monospace', 'sin SIM', 96],
        'imei_sim' => ['IMEI SIM', 'font-monospace', '', 168],
        'marca'    => ['Marca', '', '', 80],
        'modelo'   => ['Modelo', '', '', 96],
    ];
    $accesorios = [
        'cargador_usb'   => 'Cargador (Cable USB C)',
        'cargador_auto'  => 'Cargador de automóvil',
        'manos_libres'   => 'Manos libres (auricular)',
        'cd_informacion' => 'Cd de información',
    ];
    $documentos = [
        'manual_propietario' => 'Manual del Propietario',
        'procedimiento_uso'  => 'Procedimiento uso de teléfono móvil',
    ];
@endphp

@push('styles')
<style>
    .alt-tabla { width:100%; border-collapse:collapse; font-size:.82rem; }
    .alt-tabla th { font-size:.72rem; font-weight:600; color:var(--vti-suave); padding:.45rem .3rem; white-space:nowrap; text-align:left; border-bottom:1px solid var(--vti-borde); }
    .alt-tabla td { padding:.2rem .3rem; vertical-align:middle; border-bottom:1px solid var(--vti-borde); }
    .alt-tabla td.alt-n { width:34px; text-align:center; color:var(--vti-suave); }
    .alt-tabla input { width:100%; font-size:.82rem; padding:.28rem .4rem; border:1px solid var(--vti-borde); border-radius:6px; background:var(--vti-superficie, #fff); color:var(--vti-tinta, #1e293b); }
    .alt-tabla input.font-monospace { font-size:.76rem; }
    .alt-tabla input:focus { outline:2px solid var(--vti-marca-borde); border-color:var(--vti-marca); }
    .alt-tabla td.alt-rev { min-width:160px; font-size:.76rem; line-height:1.3; }
    .alt-msj { display:block; border-radius:6px; padding:.15rem .45rem; margin:.1rem 0; }
    .alt-msj.error { background:var(--vti-p-rojo, #fee2e2); color:var(--vti-p-rojo-tx, #991b1b); }
    .alt-msj.aviso { background:var(--vti-p-ambar, #fef3c7); color:var(--vti-p-ambar-tx, #92400e); }
    .alt-ok { color:var(--vti-marca); }
    .alt-sino { display:flex; justify-content:space-between; align-items:center; gap:.75rem; font-size:.84rem; padding:.3rem 0; }
    .alt-pie { position:sticky; bottom:0; z-index:5; display:flex; flex-wrap:wrap; align-items:center; gap:.75rem; padding:.75rem 1rem; margin-top:1rem; background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde); border-radius:14px; }
</style>
@endpush

@section('content')
<div class="container-fluid vti-page">

    <x-encabezado titulo="Varias actas para una persona" icono="bi-files">
        <a href="{{ route('actas_entrega_telefono.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Volver
        </a>
    </x-encabezado>

    <form id="altForm" autocomplete="off">
        <x-panel titulo="Datos comunes a todas las actas" icono="bi-person">
            <div class="row g-3" style="font-size:.86rem">
                <div class="col-md-5">
                    <label for="altPersona" class="form-label fw-semibold">Persona que recibe</label>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control" id="altPersona" name="nombre_receptor" list="altPersonas"
                               maxlength="150" placeholder="Escribe el nombre…" required>
                        <button type="button" class="btn btn-outline-primary" id="altCargar">
                            <i class="bi bi-phone me-1"></i>Cargar sus equipos
                        </button>
                    </div>
                    <div class="form-text">«Cargar sus equipos» trae los del inventario que aún no tienen acta.</div>
                </div>
                <div class="col-md-4">
                    <label for="altZona" class="form-label fw-semibold">Zona</label>
                    <input type="text" class="form-control form-control-sm" id="altZona" name="zona" maxlength="150">
                </div>
                <div class="col-md-3">
                    <label for="altFecha" class="form-label fw-semibold">Fecha de entrega</label>
                    <input type="date" class="form-control form-control-sm" id="altFecha" name="fecha_emision" value="{{ $hoy }}" required>
                </div>
                <div class="col-md-3">
                    <label for="altMarca" class="form-label fw-semibold">Marca</label>
                    <input type="text" class="form-control form-control-sm" id="altMarca" name="marca" list="altMarcas" maxlength="100">
                </div>
                <div class="col-md-3">
                    <label for="altModelo" class="form-label fw-semibold">Modelo</label>
                    <input type="text" class="form-control form-control-sm" id="altModelo" name="modelo" list="altModelos" maxlength="100">
                </div>
                <div class="col-md-3">
                    <label for="altPropiedad" class="form-label fw-semibold">Propiedad</label>
                    <select class="form-select form-select-sm" id="altPropiedad" name="propiedad">
                        <option>Empresa</option>
                        <option>Personal</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="altCompania" class="form-label fw-semibold">Compañía <span class="text-muted fw-normal">(solo con número)</span></label>
                    <input type="text" class="form-control form-control-sm" id="altCompania" name="compania" maxlength="100"
                           placeholder="La de cada línea">
                </div>
            </div>
            <datalist id="altPersonas">@foreach($personas as $v)<option value="{{ $v }}"></option>@endforeach</datalist>
            <datalist id="altMarcas">@foreach($marcas as $v)<option value="{{ $v }}"></option>@endforeach</datalist>
            <datalist id="altModelos">@foreach($modelos as $v)<option value="{{ $v }}"></option>@endforeach</datalist>
        </x-panel>

        <x-panel titulo="Teléfonos: una fila, un acta" icono="bi-phone" :relleno="false">
            <x-slot:acciones>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="altVaciar">Vaciar</button>
                <button type="button" class="btn btn-outline-primary btn-sm" id="altAgregar"><i class="bi bi-plus-lg me-1"></i>Agregar fila</button>
            </x-slot:acciones>
            <div class="px-3 pt-3 text-muted" style="font-size:.82rem">
                <i class="bi bi-clipboard-check me-1"></i>Copia las columnas en Excel y pégalas (Ctrl+V) en la primera celda:
                el IMEI, la MAC, el número y la SIM se reconocen solos, en cualquier orden.
                Marca y modelo solo se llenan si son distintos a los comunes. Una fila sin número sale como «Solo equipo».
            </div>
            <div class="table-responsive p-3">
                <table class="alt-tabla">
                    <thead>
                        <tr>
                            <th></th>
                            @foreach($columnas as $c)<th style="min-width:{{ $c[3] }}px">{{ $c[0] }}</th>@endforeach
                            <th>Revisión</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="altFilas"></tbody>
                </table>
            </div>
            <template id="altFila">
                <tr>
                    <td class="alt-n"></td>
                    @foreach($columnas as $clave => $c)
                    <td><input type="text" data-col="{{ $clave }}" class="{{ $c[1] }}" placeholder="{{ $c[2] }}" aria-label="{{ $c[0] }}"></td>
                    @endforeach
                    <td class="alt-rev"></td>
                    <td><button type="button" class="btn btn-sm btn-link text-danger p-1 alt-quitar" title="Quitar fila"><i class="bi bi-x-lg"></i></button></td>
                </tr>
            </template>
        </x-panel>

        <x-panel titulo="Condición, accesorios y documentación" icono="bi-box-seam">
            <div class="row g-4">
                <div class="col-md-3">
                    <div class="fw-semibold mb-1" style="font-size:.84rem">Condición</div>
                    @foreach(['Nuevo', 'Usado'] as $cond)
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="condicion" id="altCond{{ $cond }}" value="{{ $cond }}" @checked($cond === 'Nuevo')>
                        <label class="form-check-label" for="altCond{{ $cond }}">{{ $cond }}</label>
                    </div>
                    @endforeach
                </div>
                @foreach(['accesorios' => ['Accesorios', $accesorios], 'documentacion' => ['Documentación', $documentos]] as $grupo => [$nombreGrupo, $items])
                <div class="{{ $grupo === 'accesorios' ? 'col-md-4' : 'col-md-5' }}">
                    <div class="fw-semibold mb-1" style="font-size:.84rem">{{ $nombreGrupo }}</div>
                    @foreach($items as $clave => $texto)
                    <div class="alt-sino">
                        <span>{{ $texto }}</span>
                        <div class="btn-group btn-group-sm" role="group" aria-label="{{ $texto }}">
                            <input type="radio" class="btn-check" name="{{ $grupo }}.{{ $clave }}" id="alt_{{ $clave }}_si" value="SI">
                            <label class="btn btn-outline-success" for="alt_{{ $clave }}_si">Sí</label>
                            <input type="radio" class="btn-check" name="{{ $grupo }}.{{ $clave }}" id="alt_{{ $clave }}_no" value="NO" checked>
                            <label class="btn btn-outline-secondary" for="alt_{{ $clave }}_no">No</label>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endforeach
                <div class="col-12">
                    <label for="altObs" class="form-label fw-semibold" style="font-size:.84rem">Observación (en todas las actas)</label>
                    <textarea class="form-control form-control-sm" id="altObs" name="observacion" rows="2" maxlength="500" placeholder="(opcional)"></textarea>
                </div>
            </div>
        </x-panel>

        <div class="alt-pie">
            <span id="altResumen" class="text-muted" style="font-size:.85rem"></span>
            <div class="form-check mb-0" id="altConfirmarCaja" hidden>
                <input class="form-check-input" type="checkbox" id="altConfirmar">
                <label class="form-check-label" for="altConfirmar" style="font-size:.85rem">Generar aunque haya avisos</label>
            </div>
            <button type="submit" class="btn btn-primary ms-auto" id="altGenerar">
                <i class="bi bi-printer-fill me-1"></i><span>Generar e imprimir</span>
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const URLS = {
        equipos: @json(route('actas_entrega_telefono.lote.equipos')),
        revisar: @json(route('actas_entrega_telefono.lote.revisar')),
        guardar: @json(route('actas_entrega_telefono.lote.store')),
    };
    const MAX   = @json($maxFilas);
    const COLS  = @json(array_keys($columnas));
    const form  = document.getElementById('altForm');
    const tbody = document.getElementById('altFilas');
    const molde = document.getElementById('altFila');
    const $     = id => document.getElementById(id);

    /* ── Filas ─────────────────────────────────────────────────────────── */
    const filas  = () => [...tbody.rows];
    const celda  = (tr, col) => tr.querySelector(`[data-col="${col}"]`);
    const vacia  = tr => COLS.every(c => celda(tr, c).value.trim() === '');
    const llenas = () => filas().filter(tr => !vacia(tr));

    function agregar() {
        if (tbody.rows.length >= MAX) return null;
        const tr = molde.content.firstElementChild.cloneNode(true);
        tbody.appendChild(tr);
        numerar();
        return tr;
    }
    function numerar() { filas().forEach((tr, i) => tr.cells[0].textContent = i + 1); }
    function vaciar() {
        tbody.innerHTML = '';
        for (let i = 0; i < 5; i++) agregar();
        cambio();
    }
    /** La fila en la posición i, creándola si hace falta (null si se pasa del máximo). */
    function filaEn(i) {
        while (tbody.rows.length <= i) if (!agregar()) return null;
        return tbody.rows[i];
    }
    function comunes() {
        filas().forEach(tr => {
            celda(tr, 'marca').placeholder  = $('altMarca').value;
            celda(tr, 'modelo').placeholder = $('altModelo').value;
        });
    }

    /* ── Pegar desde Excel ─────────────────────────────────────────────── */
    const limpio = v => v.replace(/[\s:.\-]/g, '');
    function tipoDeTitulo(t) {
        t = t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        if (/\bsim\b|iccid|chip/.test(t)) return 'imei_sim';
        if (/imei/.test(t))   return 'imei';
        if (/\bmac\b/.test(t)) return 'mac';
        if (/marca/.test(t))  return 'marca';
        if (/modelo/.test(t)) return 'modelo';
        if (/serie|serial/.test(t)) return null;
        if (/telefono|linea|celular|numero/.test(t)) return 'numero';
        return null;
    }
    function tipoDeDato(v) {
        const s = limpio(v);
        if (/^\d+([.,]\d+)?E\+?\d+$/i.test(v.trim())) return 'imei';   // Excel recortó el número
        if (/^\d{14,16}$/.test(s)) return 'imei';
        if (/^\d{18,20}F?$/i.test(s)) return 'imei_sim';
        if (/^[0-9a-f]{12}$/i.test(s)) return 'mac';
        if (/^\+?\d{8,11}$/.test(s)) return 'numero';
        return null;
    }
    function tipoDeColumna(valores) {
        const cuenta = {};
        const con = valores.filter(v => v.trim() !== '');
        con.forEach(v => { const t = tipoDeDato(v); if (t) cuenta[t] = (cuenta[t] || 0) + 1; });
        const [mejor] = Object.entries(cuenta).sort((a, b) => b[1] - a[1]);
        return mejor && mejor[1] * 2 > con.length ? mejor[0] : null;
    }

    function pegar(texto, desdeFila, desdeCol) {
        let datos = texto.replace(/\r\n?/g, '\n').split('\n').map(l => l.split('\t').map(c => c.trim()));
        datos = datos.filter(f => f.some(c => c !== ''));
        if (!datos.length) return;

        const ancho = Math.max(...datos.map(f => f.length));
        const col = j => datos.map(f => f[j] || '');
        let destino, sobran = [];

        const conTitulo = datos.length > 1 && datos[0].some(tipoDeTitulo) && !datos[0].some(tipoDeDato);
        const titulos = conTitulo ? datos.shift() : [];
        destino = Array.from({ length: ancho }, (_, j) => tipoDeTitulo(titulos[j] || '') || tipoDeColumna(col(j)));
        // Dos columnas del mismo tipo (p. ej. IMEI 1 e IMEI 2): vale la primera.
        destino = destino.map((d, j) => d && destino.indexOf(d) === j ? d : null);

        if (destino.some(Boolean)) {
            destino.forEach((d, j) => { if (!d && col(j).some(Boolean)) sobran.push(titulos[j] || `columna ${j + 1}`); });
        } else {
            destino = destino.map((_, j) => COLS[COLS.indexOf(desdeCol) + j] || null);   // nada reconocible: en orden
        }

        let puestas = 0;
        for (const f of datos) {
            const tr = filaEn(desdeFila + puestas);
            if (!tr) { vtiAviso(`Se pegaron ${puestas} de ${datos.length} filas: el máximo por vez es ${MAX}.`, 'aviso'); break; }
            destino.forEach((d, j) => { if (d) celda(tr, d).value = f[j] || ''; });
            puestas++;
        }
        if (sobran.length) vtiAviso(`No se usaron estas columnas: ${sobran.join(', ')}.`, 'aviso');
        comunes();
        cambio();
    }

    tbody.addEventListener('paste', e => {
        const input = e.target.closest('[data-col]');
        const texto = e.clipboardData?.getData('text/plain') || '';
        if (!input || !/[\t\n\r]/.test(texto.replace(/[\r\n]+$/, ''))) return;   // una sola celda: pegado normal
        e.preventDefault();
        pegar(texto, input.closest('tr').sectionRowIndex, input.dataset.col);
    });
    // Enter avanza (los lectores de código de barras lo mandan al final): IMEI → MAC → fila siguiente.
    tbody.addEventListener('keydown', e => {
        const input = e.target.closest('[data-col]');
        if (e.key !== 'Enter' || !input) return;
        e.preventDefault();
        const tr = input.closest('tr');
        const sig = input.dataset.col === 'imei' ? tr : filaEn(tr.sectionRowIndex + 1);
        if (sig) celda(sig, input.dataset.col === 'imei' ? 'mac' : 'imei').focus();
    });
    tbody.addEventListener('click', e => {
        if (!e.target.closest('.alt-quitar')) return;
        e.target.closest('tr').remove();
        if (!tbody.rows.length) agregar();
        numerar(); comunes(); cambio();
    });
    tbody.addEventListener('input', () => cambio());
    $('altAgregar').addEventListener('click', () => { const tr = agregar(); if (tr) { comunes(); celda(tr, 'imei').focus(); } });
    $('altVaciar').addEventListener('click', () => { vaciar(); comunes(); });
    $('altMarca').addEventListener('input', comunes);
    $('altModelo').addEventListener('input', comunes);

    /* ── Servidor ──────────────────────────────────────────────────────── */
    async function pedir(url, cuerpo) {
        const op = { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
        if (cuerpo) {
            op.method = 'POST';
            op.headers['Content-Type'] = 'application/json';
            op.headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
            op.body = JSON.stringify(cuerpo);
        }
        const r = await fetch(url, op);
        const json = await r.json().catch(() => ({}));
        if (r.status === 419 || r.status === 401) json.message = 'La sesión expiró: abre VTI en otra pestaña, inicia sesión y recarga esta página.';
        return { ok: r.ok, estado: r.status, json };
    }
    const leerFilas = () => llenas().map(tr => {
        const f = { n: tr.sectionRowIndex + 1 };
        COLS.forEach(c => f[c] = celda(tr, c).value.trim());
        return f;
    });

    /* ── Revisión en vivo ──────────────────────────────────────────────── */
    let vuelta = 0, reloj, hayAvisos = false;
    function cambio() {
        const n = llenas().length;
        $('altGenerar').querySelector('span').textContent = n ? `Generar e imprimir ${n} acta${n === 1 ? '' : 's'}` : 'Generar e imprimir';
        const v = ++vuelta;   // lo que esté en camino ya no corresponde a lo que se ve
        clearTimeout(reloj);
        reloj = setTimeout(() => revisar(v), 450);
    }
    async function revisar(v) {
        const datos = leerFilas();
        if (!datos.length) return pintar({ errores: {}, avisos: {} });
        try {
            const r = await pedir(URLS.revisar, { filas: datos });
            if (v === vuelta && r.ok) pintar(r.json);
        } catch (e) { /* sin red: igual se revisa al generar */ }
    }
    function pintar({ errores = {}, avisos = {} }) {
        filas().forEach((tr, i) => {
            const caja = tr.querySelector('.alt-rev');
            caja.textContent = '';
            if (vacia(tr)) return;
            const poner = (textos, clase) => (textos || []).forEach(t => {
                const s = document.createElement('span'); s.className = 'alt-msj ' + clase; s.textContent = t; caja.appendChild(s);
            });
            poner(errores[i + 1], 'error');
            poner(avisos[i + 1], 'aviso');
            if (!caja.childNodes.length) caja.innerHTML = '<i class="bi bi-check-circle-fill alt-ok" title="Sin observaciones"></i>';
        });
        const e = Object.keys(errores).length, a = Object.keys(avisos).length, n = llenas().length;
        hayAvisos = a > 0;
        $('altConfirmarCaja').hidden = !hayAvisos;
        if (!hayAvisos) $('altConfirmar').checked = false;
        const de = (x, uno, varios) => `${x} ${x === 1 ? uno : varios}`;
        $('altResumen').textContent = !n ? 'Aún no hay teléfonos en la lista.'
            : [de(n, 'teléfono', 'teléfonos'), e ? de(e, 'fila por corregir', 'filas por corregir') : '', a ? de(a, 'fila con aviso', 'filas con aviso') : '']
                .filter(Boolean).join(' · ');
    }

    /* ── Equipos de la persona ─────────────────────────────────────────── */
    const masFrecuente = vs => {
        const c = {}; vs.filter(Boolean).forEach(v => c[v] = (c[v] || 0) + 1);
        return (Object.entries(c).sort((a, b) => b[1] - a[1])[0] || [''])[0];
    };
    $('altCargar').addEventListener('click', async function () {
        const persona = $('altPersona').value.trim();
        if (!persona) { $('altPersona').focus(); return vtiAviso('Escribe primero el nombre de la persona.', 'aviso'); }
        this.disabled = true;
        try {
            const r = await pedir(URLS.equipos + '?persona=' + encodeURIComponent(persona));
            if (!r.ok) return vtiAviso(r.json.message || 'No se pudieron traer los equipos.', 'error');
            const todos = r.json;
            if (!todos.length) return vtiAviso(`No hay equipos en el inventario a nombre de ${persona}.`, 'aviso');

            const conActa = todos.filter(e => e.acta);
            const yaEstan = new Set(leerFilas().flatMap(f => [limpio(f.imei), limpio(f.mac)]).filter(Boolean).map(v => v.toLowerCase()));
            const nuevos = todos.filter(e => !e.acta && ![e.imei, e.mac].some(v => v && yaEstan.has(limpio(v).toLowerCase())));

            const ponerSiVacio = (id, v) => { if (!$(id).value.trim() && v) $(id).value = v; };
            ponerSiVacio('altMarca',  masFrecuente(nuevos.map(e => e.marca)));
            ponerSiVacio('altZona',   masFrecuente(nuevos.map(e => e.zona)));
            const marca = $('altMarca').value.trim();
            ponerSiVacio('altModelo', masFrecuente(nuevos.filter(e => e.marca === marca).map(e => e.modelo)));
            const modelo = $('altModelo').value.trim();
            const propiedad = masFrecuente(nuevos.map(e => e.propiedad));
            if (propiedad) $('altPropiedad').value = propiedad;

            // Se agregan después de la última fila con datos.
            let i = filas().reduce((u, tr, k) => vacia(tr) ? u : k + 1, 0), puestos = 0;
            for (const e of nuevos) {
                const tr = filaEn(i++);
                if (!tr) { vtiAviso(`Se cargaron ${puestos} de ${nuevos.length}: el máximo por vez es ${MAX}.`, 'aviso'); break; }
                ['imei', 'mac', 'numero', 'imei_sim'].forEach(c => celda(tr, c).value = e[c]);
                celda(tr, 'marca').value  = e.marca  === marca  ? '' : e.marca;
                celda(tr, 'modelo').value = e.modelo === modelo ? '' : e.modelo;
                puestos++;
            }
            comunes();
            cambio();
            const yaCon = conActa.length ? ` ${conActa.length} ya ${conActa.length === 1 ? 'tiene' : 'tienen'} acta y no se ${conActa.length === 1 ? 'cargó' : 'cargaron'} (N° ${conActa.map(e => e.acta).join(', ')}).` : '';
            vtiAviso((puestos ? `Equipos cargados: ${puestos}.` : 'No hay equipos nuevos que cargar.') + yaCon, puestos ? 'exito' : 'aviso', { duracion: 9000 });
        } catch (e) {
            vtiAviso('No se pudieron traer los equipos.', 'error');
        } finally { this.disabled = false; }
    });

    /* ── Generar ───────────────────────────────────────────────────────── */
    form.addEventListener('submit', async e => {
        e.preventDefault();
        const datos = { accesorios: {}, documentacion: {}, filas: leerFilas(), confirmar: $('altConfirmar').checked };
        if (!datos.filas.length) return vtiAviso('Agrega al menos un teléfono.', 'aviso');
        new FormData(form).forEach((v, k) => {
            const [grupo, clave] = k.split('.');
            if (clave) datos[grupo][clave] = v; else datos[k] = v;
        });

        const boton = $('altGenerar');
        boton.disabled = true;
        clearTimeout(reloj); ++vuelta;
        try {
            const r = await pedir(URLS.guardar, datos);
            if (r.ok && r.json.url) { location.href = r.json.url; return; }   // el botón queda bloqueado: ya se generaron
            if (r.json.errores || r.json.avisos) pintar(r.json);
            vtiAviso(r.json.message && !r.json.errors ? r.json.message : '', r.estado === 409 ? 'aviso' : 'error',
                r.json.errors ? { titulo: 'Corrige los siguientes campos:', lista: Object.values(r.json.errors).flat() }
                              : (r.json.message ? {} : { titulo: 'No se pudieron generar las actas.' }));
        } catch (err) {
            vtiAviso('No hubo respuesta del servidor. Antes de reintentar, mira en el listado si las actas ya se generaron.', 'error');
        }
        boton.disabled = false;
    });
    // Al volver con «Atrás» desde la impresión, la lista sigue aquí: se revisa de nuevo y avisará que ya tienen acta.
    window.addEventListener('pageshow', e => { if (e.persisted) { $('altGenerar').disabled = false; cambio(); } });

    vaciar();
    pintar({});
})();
</script>
@endpush
