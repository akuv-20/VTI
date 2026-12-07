{{--
    Asistente de importación en tres pasos (Entel y Movistar):
      1. Archivo: se suelta o se elige; se sube al tiro a «previsualizar».
      2. Revisar: resumen, comparación con la factura anterior y cada fila
         con su estado (cruza, no está en el sistema, línea inactiva, falta).
      3. Importar: se envía solo el token; el servidor vuelve a leer el mismo
         archivo (ver App\Services\Importaciones\AsistenteImportacion).

    Variables: $titulo, $icono, $acepta (".zip"), $tipoArchivo («ZIP»),
    $urlPrevia, $urlGuardar, $urlVolver, $conPeriodo (bool), $instrucciones (lista HTML).
--}}
<style>
    .ia { max-width:1100px; margin:0 auto; }
    .ia-pasos { display:flex; gap:.5rem; list-style:none; padding:0; margin:0 0 1.25rem; counter-reset:paso; }
    .ia-pasos li { flex:1; display:flex; align-items:center; gap:.55rem; font-size:.84rem; font-weight:600; color:var(--vti-suave);
                   padding:.6rem .8rem; border-radius:12px; background:var(--vti-superficie); border:1px solid var(--vti-borde); counter-increment:paso; }
    .ia-pasos li::before { content:counter(paso); width:24px; height:24px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center;
                           font-size:.75rem; background:var(--vti-superficie-2); border:1px solid var(--vti-borde); flex-shrink:0; }
    .ia-pasos li.activo { color:var(--vti-tinta); border-color:var(--vti-marca); box-shadow:0 0 0 3px rgba(0,105,90,.12); }
    .ia-pasos li.activo::before { background:#00695a; border-color:#00695a; color:#fff; }
    .ia-pasos li.hecho::before { content:'✓'; background:#16a34a; border-color:#16a34a; color:#fff; }
    .ia-zona { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:.4rem; text-align:center; cursor:pointer;
               min-height:210px; border:2px dashed var(--vti-borde); border-radius:16px; background:var(--vti-superficie); padding:1.5rem;
               transition:border-color .15s, background .15s, transform .15s; }
    .ia-zona:hover, .ia-zona.encima { border-color:var(--vti-marca); background:rgba(0,105,90,.05); }
    .ia-zona.encima { transform:scale(1.01); }
    .ia-zona > i { font-size:2.4rem; color:var(--vti-marca); }
    .ia-zona strong { font-size:1.02rem; color:var(--vti-tinta); }
    .ia-zona small { color:var(--vti-suave); }
    .ia-zona.bloqueada { opacity:.55; pointer-events:none; }
    .ia-subida { margin-top:1rem; }
    .ia-barra { height:6px; border-radius:4px; background:var(--vti-superficie-2); overflow:hidden; }
    .ia-barra b { display:block; height:100%; width:0; background:var(--vti-marca); transition:width .2s; }
    .ia-barra.leyendo b { width:100% !important; background:linear-gradient(90deg,var(--vti-marca) 0 40%,#9fd1c2 50%,var(--vti-marca) 60% 100%); background-size:200% 100%; animation:iaLee 1s linear infinite; }
    @keyframes iaLee { to { background-position:-200% 0; } }
    .ia-instr { margin:1rem 0 0; padding-left:1.1rem; color:var(--vti-suave); font-size:.84rem; }
    .ia-instr li { margin:.2rem 0; }
    .ia-meta { display:flex; flex-wrap:wrap; gap:.4rem 1.4rem; font-size:.85rem; color:var(--vti-suave); margin-bottom:1rem; }
    .ia-meta b { color:var(--vti-tinta); font-weight:700; }
    .ia-errores { border:1px solid var(--vti-p-rojo-bd, #fecaca); background:var(--vti-p-rojo, #fef2f2); color:var(--vti-p-rojo-tx, #991b1b); border-radius:12px; padding:.8rem 1rem; margin-bottom:1rem; font-size:.88rem; }
    .ia-errores a { color:inherit; font-weight:700; }
    [data-bs-theme=dark] .ia-errores { background:rgba(239,68,68,.12); border-color:rgba(239,68,68,.35); color:#fca5a5; }
    .ia-compara { font-size:.82rem; color:var(--vti-suave); margin:-.25rem 0 1rem; }
    .ia-compara .sube { color:#dc2626; font-weight:700; } .ia-compara .baja { color:#16a34a; font-weight:700; }
    .ia-filtros { display:flex; flex-wrap:wrap; gap:.4rem; align-items:center; margin-bottom:.6rem; }
    .ia-filtros button { font-size:.78rem; font-weight:600; border-radius:20px; padding:.25rem .75rem; border:1px solid var(--vti-borde);
                         background:var(--vti-superficie); color:var(--vti-texto); }
    .ia-filtros button[aria-pressed=true] { background:#00695a; border-color:#00695a; color:#fff; }
    .ia-filtros button span { opacity:.7; margin-left:.25rem; }
    .ia-filtros input { margin-left:auto; max-width:240px; }
    .ia-tabla { max-height:52vh; overflow:auto; }
    .ia-tabla thead th { position:sticky; top:0; z-index:1; }
    .ia-est { font-size:.7rem; font-weight:700; border-radius:20px; padding:.15rem .55rem; white-space:nowrap; }
    .ia-est.cruza { background:var(--vti-p-verde, #dcfce7); color:var(--vti-p-verde-tx, #166534); } .ia-est.sin_sistema { background:var(--vti-p-ambar, #fef3c7); color:var(--vti-p-ambar-tx, #92400e); }
    .ia-est.inactiva { background:var(--vti-p-rojo, #fee2e2); color:var(--vti-p-rojo-tx, #991b1b); } .ia-est.falta { background:#e2e8f0; color:#334155; }
    .ia-pie { position:sticky; bottom:0; z-index:2; display:flex; flex-wrap:wrap; gap:.6rem; align-items:center; justify-content:space-between;
              margin-top:1rem; padding:.75rem 1rem; border-radius:14px; background:var(--vti-superficie); border:1px solid var(--vti-borde);
              box-shadow:0 -8px 24px -16px rgba(15,23,42,.35); }
    .ia-pie small { color:var(--vti-suave); flex:1; min-width:0; text-align:center; }
    .ia .vx-kpi-l { white-space:normal; }
    @media (max-width: 900px) { .ia-pie small { display:none; } .ia-pasos li { font-size:.76rem; padding:.45rem .55rem; } }
</style>

<div class="container-fluid vti-page ia" id="ia" data-previa="{{ $urlPrevia }}">
    <x-encabezado :titulo="$titulo" :icono="$icono">
        <a href="{{ $urlVolver }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>

    <ol class="ia-pasos" aria-label="Pasos">
        <li class="activo" data-paso="1">Archivo</li>
        <li data-paso="2">Revisar</li>
        <li data-paso="3">Importar</li>
    </ol>

    <form action="{{ $urlGuardar }}" method="POST" id="iaForm">
        @csrf
        <input type="hidden" name="token" id="iaToken">

        {{-- ── Paso 1: archivo ───────────────────────────────────────── --}}
        <section data-seccion="1">
            @if($conPeriodo)
                <x-panel titulo="Período de facturación" icono="bi-calendar3" class="mb-3">
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <select name="periodo_mes" id="iaMes" class="form-select" style="max-width:180px" required>
                            <option value="">Mes</option>
                            @foreach(['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $i => $mes)
                                <option value="{{ $i + 1 }}" @selected(old('periodo_mes') == $i + 1)>{{ $mes }}</option>
                            @endforeach
                        </select>
                        <select name="periodo_anio" id="iaAnio" class="form-select" style="max-width:120px" required>
                            @for($y = now()->year; $y >= 2020; $y--)
                                <option value="{{ $y }}" @selected(old('periodo_anio', now()->year) == $y)>{{ $y }}</option>
                            @endfor
                        </select>
                        <small class="text-muted">No viene en el archivo: elígelo antes de subirlo.</small>
                    </div>
                </x-panel>
            @endif

            <label class="ia-zona" id="iaZona" for="iaArchivo">
                <i class="bi bi-cloud-arrow-up"></i>
                <strong>Suelta aquí el archivo {{ $tipoArchivo }}</strong>
                <small>o haz clic para elegirlo · se revisa antes de importar nada</small>
            </label>
            <input type="file" id="iaArchivo" accept="{{ $acepta }}" hidden>

            <div class="ia-subida" id="iaSubida" hidden>
                <div class="d-flex justify-content-between mb-1"><small id="iaSubidaTxt"></small><small id="iaSubidaPct"></small></div>
                <div class="ia-barra" id="iaBarra"><b></b></div>
            </div>
            <div class="ia-errores mt-3" id="iaError" role="alert" hidden></div>

            <ul class="ia-instr">
                @foreach($instrucciones as $linea)<li>{!! $linea !!}</li>@endforeach
            </ul>
        </section>

        {{-- ── Paso 2: revisar ───────────────────────────────────────── --}}
        <section data-seccion="2" hidden>
            <div class="ia-meta" id="iaMeta"></div>
            <div class="ia-errores" id="iaBloqueos" hidden></div>
            <div class="vx-kpis" id="iaKpis"></div>
            <div class="ia-compara" id="iaCompara"></div>

            <x-panel titulo="Detalle del archivo" icono="bi-list-check" :relleno="false">
                <div class="p-2 pb-0">
                    <div class="ia-filtros" id="iaFiltros" role="group" aria-label="Filtrar filas">
                        <input type="search" class="form-control form-control-sm" id="iaBuscar" placeholder="Buscar número, usuario o plan…">
                    </div>
                </div>
                <div class="ia-tabla">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size:.84rem">
                        <thead class="table-light"><tr><th>Número</th><th>Estado</th><th>Usuario en el sistema</th><th>Empresa</th><th>Plan / producto</th><th class="text-end">Monto neto</th></tr></thead>
                        <tbody id="iaFilas"></tbody>
                    </table>
                </div>
            </x-panel>

            <div class="ia-pie">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="iaOtro"><i class="bi bi-arrow-counterclockwise me-1"></i>Cambiar archivo</button>
                <small id="iaNota">Las filas que no están en el sistema se importan igual: luego se cruzan con «Re-cruzar líneas».</small>
                <button type="submit" class="btn btn-success" id="iaImportar" disabled><i class="bi bi-check2-circle me-1"></i>Importar</button>
            </div>
        </section>
    </form>
</div>

<script>
(() => {
    const raiz = document.getElementById('ia'), form = document.getElementById('iaForm');
    const zona = document.getElementById('iaZona'), entrada = document.getElementById('iaArchivo');
    const mes = document.getElementById('iaMes'), anio = document.getElementById('iaAnio');
    const $ = id => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const fmt = n => '$' + new Intl.NumberFormat('es-CL').format(Math.round(n || 0));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
    const ESTADOS = {
        cruza:       ['Cruza', 'Con una línea activa del sistema'],
        sin_sistema: ['No está en el sistema', 'Se importa sin línea asociada'],
        inactiva:    ['Línea inactiva', 'Se sigue cobrando una línea dada de baja'],
        falta:       ['Falta en el archivo', 'Línea activa que venía en facturas anteriores'],
    };
    let pendiente = null, datos = null, filtro = 'todas';

    function paso(n) {
        document.querySelectorAll('.ia-pasos li').forEach(li => {
            const p = +li.dataset.paso;
            li.classList.toggle('activo', p === n);
            li.classList.toggle('hecho', p < n);
        });
        document.querySelectorAll('[data-seccion]').forEach(s => s.hidden = +s.dataset.seccion !== Math.min(n, 2));
    }
    function error(texto) { $('iaError').textContent = texto; $('iaError').hidden = !texto; }

    // ── Paso 1 ──
    function elegido(archivo) {
        if (!archivo) return;
        error('');
        if (mes && !mes.value) { pendiente = archivo; error(`Elige el mes de facturación: «${archivo.name}» se revisa apenas lo hagas.`); mes.focus(); return; }
        subir(archivo);
    }
    function subir(archivo) {
        pendiente = null;
        const fd = new FormData();
        fd.append('archivo', archivo);
        if (mes) { fd.append('periodo_mes', mes.value); fd.append('periodo_anio', anio.value); }
        const xhr = new XMLHttpRequest();
        xhr.open('POST', raiz.dataset.previa);
        xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
        xhr.setRequestHeader('Accept', 'application/json');
        zona.classList.add('bloqueada');
        $('iaSubida').hidden = false;
        $('iaBarra').classList.remove('leyendo');
        $('iaBarra').firstElementChild.style.width = '0';
        $('iaSubidaTxt').textContent = `Subiendo ${archivo.name}…`;
        xhr.upload.onprogress = e => {
            if (!e.lengthComputable) return;
            const pct = Math.round(e.loaded / e.total * 100);
            $('iaBarra').firstElementChild.style.width = pct + '%';
            $('iaSubidaPct').textContent = pct + ' %';
            if (pct === 100) { $('iaBarra').classList.add('leyendo'); $('iaSubidaTxt').textContent = 'Leyendo el archivo y cruzando con las líneas del sistema…'; $('iaSubidaPct').textContent = ''; }
        };
        xhr.onload = () => {
            zona.classList.remove('bloqueada');
            $('iaSubida').hidden = true;
            let d = {};
            try { d = JSON.parse(xhr.responseText); } catch (e) {}
            if (xhr.status === 200 && d.token) { mostrar(d); return; }
            if (xhr.status === 419) return error('La sesión venció: recarga la página e inténtalo de nuevo.');
            const val = d.errors ? Object.values(d.errors).flat().join(' ') : '';
            error(d.mensaje || val || `No se pudo revisar el archivo (error ${xhr.status}).`);
        };
        xhr.onerror = () => { zona.classList.remove('bloqueada'); $('iaSubida').hidden = true; error('No se pudo subir el archivo: revisa la conexión.'); };
        xhr.send(fd);
    }

    entrada.addEventListener('change', () => { elegido(entrada.files[0]); entrada.value = ''; });
    ['dragenter', 'dragover'].forEach(ev => zona.addEventListener(ev, e => { e.preventDefault(); zona.classList.add('encima'); }));
    ['dragleave', 'drop'].forEach(ev => zona.addEventListener(ev, e => { e.preventDefault(); zona.classList.remove('encima'); }));
    zona.addEventListener('drop', e => elegido(e.dataTransfer.files[0]));
    // Un archivo soltado fuera de la zona no debe abrirse en el navegador.
    window.addEventListener('dragover', e => e.preventDefault());
    window.addEventListener('drop', e => e.preventDefault());
    mes?.addEventListener('change', () => { if (pendiente && mes.value) subir(pendiente); });

    // ── Paso 2 ──
    function mostrar(d) {
        datos = d;
        $('iaToken').value = d.token;
        const m = d.meta, r = d.resumen;
        $('iaMeta').innerHTML = [
            ['Archivo', m.archivo], ['Folio', m.folio], ['Servicio', m.tipo_servicio === 'Movil' ? 'Móvil' : m.tipo_servicio],
            ['Período', m.periodo], m.emision ? ['Emisión', m.emision] : null,
        ].filter(Boolean).map(([k, v]) => `<span>${k}: <b>${esc(v)}</b></span>`).join('');

        $('iaBloqueos').hidden = !d.errores.length;
        $('iaBloqueos').innerHTML = d.errores.map(e => `<div><i class="bi bi-x-octagon me-1"></i>${esc(e.texto)}${e.url ? ` <a href="${esc(e.url)}">Ver la importación</a>` : ''}</div>`).join('');

        const kpi = (valor, etiqueta, tono, icono, detalle = '') => `<div class="vx-kpi vx-kpi-${tono}"><span class="vx-kpi-ico"><i class="bi ${icono}"></i></span>
            <span class="vx-kpi-txt"><span class="vx-kpi-n">${valor}</span><span class="vx-kpi-l">${etiqueta}${detalle ? ` <small>· ${detalle}</small>` : ''}</span></span></div>`;
        $('iaKpis').innerHTML = kpi(r.total, 'líneas en el archivo', 'info', 'bi-list-ol', fmt(r.monto))
            + kpi(r.cruzan, 'cruzan con el sistema', 'exito', 'bi-check2-circle')
            + kpi(r.sin_sistema, 'no están en el sistema', r.sin_sistema ? 'aviso' : 'neutro', 'bi-question-circle', r.sin_sistema ? fmt(r.monto_sin_sistema) : '')
            + kpi(r.inactivas, 'líneas inactivas cobradas', r.inactivas ? 'peligro' : 'neutro', 'bi-telephone-x')
            + kpi(r.faltantes, 'faltan en el archivo', r.faltantes ? 'aviso' : 'neutro', 'bi-eye-slash');

        const a = d.anterior;
        if (a && a.monto) {
            const dif = (r.monto - a.monto) / a.monto * 100;
            $('iaCompara').innerHTML = `Comparado con la factura anterior (<a href="${esc(a.url)}">folio ${esc(a.folio)}, ${esc(a.periodo)}</a>: ${a.lineas} líneas, ${fmt(a.monto)}): `
                + `<span class="${dif > 0 ? 'sube' : 'baja'}">${dif > 0 ? '+' : ''}${dif.toFixed(1).replace('.', ',')} %</span> en monto, `
                + `${r.total - a.lineas >= 0 ? '+' : ''}${r.total - a.lineas} líneas.`;
        } else {
            $('iaCompara').textContent = a ? '' : 'Es la primera factura de este tipo: no hay una anterior con que comparar.';
        }

        // Filtros: solo los estados que aparecen.
        const cuenta = { todas: r.total + r.faltantes, cruza: r.cruzan, sin_sistema: r.sin_sistema, inactiva: r.inactivas, falta: r.faltantes };
        filtro = r.sin_sistema || r.inactivas || r.faltantes ? 'problemas' : 'todas';
        cuenta.problemas = r.sin_sistema + r.inactivas + r.faltantes;
        const nombres = { todas: 'Todas', problemas: 'Para revisar', cruza: 'Cruzan', sin_sistema: 'No están', inactiva: 'Inactivas', falta: 'Faltan' };
        $('iaFiltros').querySelectorAll('button').forEach(b => b.remove());
        Object.keys(nombres).filter(k => cuenta[k] || k === 'todas').reverse().forEach(k => {
            const b = document.createElement('button');
            b.type = 'button'; b.dataset.f = k;
            b.innerHTML = `${nombres[k]}<span>${cuenta[k]}</span>`;
            $('iaFiltros').prepend(b);
        });
        $('iaBuscar').value = '';
        pintar();

        $('iaImportar').disabled = d.errores.length > 0;
        $('iaImportar').innerHTML = `<i class="bi bi-check2-circle me-1"></i>Importar ${r.total} ${r.total === 1 ? 'línea' : 'líneas'}`;
        paso(2);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function pintar() {
        $('iaFiltros').querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b.dataset.f === filtro));
        const q = $('iaBuscar').value.trim().toLowerCase();
        const todas = datos.filas.concat(datos.faltantes.map(f => ({ ...f, estado: 'falta', plan: null, monto: null, empresa: null })));
        const vis = todas.filter(f => (filtro === 'todas' || f.estado === filtro || (filtro === 'problemas' && f.estado !== 'cruza'))
            && (!q || `${f.numero} ${f.usuario ?? ''} ${f.plan ?? ''} ${f.empresa ?? ''}`.toLowerCase().includes(q)));
        $('iaFilas').innerHTML = vis.length ? vis.slice(0, 1000).map(f => `<tr>
            <td class="font-monospace">${f.url ? `<a href="${esc(f.url)}" target="_blank" class="text-decoration-none">${esc(f.numero)}</a>` : esc(f.numero)}</td>
            <td><span class="ia-est ${f.estado}" title="${esc(ESTADOS[f.estado][1])}">${ESTADOS[f.estado][0]}</span></td>
            <td>${f.usuario ? esc(f.usuario) : '<span class="text-muted">—</span>'}</td>
            <td>${f.empresa ? esc(f.empresa) : '<span class="text-muted">—</span>'}</td>
            <td class="text-muted">${esc(f.plan ?? '')}</td>
            <td class="text-end">${f.monto === null ? '<span class="text-muted">—</span>' : fmt(f.monto)}</td></tr>`).join('')
            : '<tr><td colspan="6" class="text-center text-muted py-4">Nada que mostrar con este filtro.</td></tr>';
    }
    $('iaFiltros').addEventListener('click', e => { const b = e.target.closest('button'); if (b) { filtro = b.dataset.f; pintar(); } });
    $('iaBuscar').addEventListener('input', pintar);
    $('iaBuscar').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    $('iaOtro').addEventListener('click', () => { $('iaToken').value = ''; datos = null; paso(1); entrada.click(); });

    // ── Paso 3 ──
    form.addEventListener('submit', e => {
        if (!$('iaToken').value || (datos && datos.errores.length)) { e.preventDefault(); return; }
        paso(3);
        $('iaImportar').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Importando…';
    });
})();
</script>
