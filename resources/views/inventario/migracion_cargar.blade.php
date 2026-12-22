@extends('layouts.app')

@section('content')
@php
    $origen  = $mig->origen();
    $destino = $mig->destino();
    $estados = \App\Models\MigracionGlpiEquipo::ESTADOS;
    $sinPar  = collect($ubicaciones)->filter(fn($id) => $id === null)->count();
@endphp
<style>
/* mc- : cargar a Helpdesk */
.mc-tabs { display:flex; flex-wrap:wrap; gap:.35rem; }
.mc-tabs a { text-decoration:none; font-size:.8rem; padding:.3rem .7rem; border-radius:20px; border:1px solid var(--vti-borde, #e2e8f0);
             color:var(--vti-texto, #334155); background:var(--vti-superficie, #fff); white-space:nowrap; }
.mc-tabs a.on { background:#00695a; border-color:#00695a; color:#fff; }
.mc-tabs a b { margin-left:.25rem; }
.mc-tabla td { vertical-align:middle; font-size:.82rem; }
.mc-tabla .sub { display:block; color:var(--vti-suave, #64748b); font-size:.72rem; }
.mc-ojo { display:block; font-size:.74rem; color:var(--vti-p-ambar-tx, #92400e); }
.mc-chip { display:inline-flex; align-items:center; gap:.25rem; font-size:.7rem; font-weight:700; padding:1px 8px; border-radius:20px; white-space:nowrap;
           color:var(--mc-c); background:color-mix(in srgb, var(--mc-c) 12%, transparent); }
.mc-nota { padding:.6rem .8rem; border-radius:10px; font-size:.82rem; margin-bottom:1rem;
           background:var(--vti-p-ambar, #fffbeb); color:var(--vti-p-ambar-tx, #78350f); border:1px solid var(--vti-p-ambar-bd, #fcd34d); }
.mc-nota a { color:inherit; font-weight:600; }
.mc-ubic { display:grid; grid-template-columns:repeat(auto-fill, minmax(330px, 1fr)); gap:.5rem 1rem; }
.mc-ubic label { font-size:.78rem; }
.mc-pie { position:sticky; bottom:0; z-index:5; display:flex; align-items:center; gap:.8rem; flex-wrap:wrap; padding:.6rem 1rem;
          background:var(--vti-superficie, #fff); border-top:1px solid var(--vti-borde, #e2e8f0); }
.mc-avance { flex:1 1 260px; }
.mc-avance .progress { height:8px; background:var(--vti-borde, #e2e8f0); }
.mc-avance .progress-bar { background:#00695a; }
.mc-tabla tr.mc-hecho td { opacity:.6; }
.mc-ya { display:block; font-size:.74rem; font-weight:600; color:var(--vti-p-verde-tx, #166534); }
.mc-mal { display:block; font-size:.74rem; color:var(--vti-p-rojo-tx, #b91c1c); }
</style>

<div class="container-fluid vti-page">
    <x-encabezado titulo="Cargar a Helpdesk" icono="bi-cloud-upload">
        <a href="{{ route('inventario.migracion.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Migración GLPI</a>
    </x-encabezado>

    <p class="small text-muted mb-3">
        Crea en {{ $destino->host() }} la ficha de los equipos que siguen solo en {{ $origen->host() }}, sin esperar al agente.
        Al instalarlo, el agente debería completar esa misma ficha (la busca por serial y UUID, o por nombre).
        Software, discos y antivirus llegan recién con él.
    </p>

    @if($error)
        <div class="mc-nota"><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $error }}</div>
    @elseif($falta === 'config')
        <div class="mc-nota"><i class="bi bi-gear me-1"></i>Falta el App-Token de la API de Helpdesk en Admin → Configuración: puedes revisar la lista, pero no cargar.</div>
    @elseif($falta === 'token')
        <div class="mc-nota"><i class="bi bi-key me-1"></i>Para cargar falta tu token de Helpdesk.
            @can('acceso_inventario_asignacion')<a href="{{ route('inventario.asignacion.index') }}">Ingrésalo en Asignación rápida</a> y vuelve aquí.@else Se ingresa en Asignación rápida; pide acceso a un administrador.@endcan
        </div>
    @endif
    @if($errors->any())
        <div class="mc-nota"><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('inventario.migracion.cargar.enviar') }}" id="mc-form" data-maximo="{{ $maximo }}" data-tanda="{{ $tanda }}">
        @csrf

        @if($ubicaciones)
        <x-panel class="mb-3">
            <details @if($sinPar) open @endif>
                <summary class="fw-semibold small">Ubicaciones: a cuál de Helpdesk va cada una
                    @if($sinPar)<span class="text-muted fw-normal">({{ $sinPar }} sin equivalente: esos equipos van sin ubicación)</span>@endif
                </summary>
                <div class="mc-ubic mt-3">
                    @foreach($ubicaciones as $u => $id)
                        <div>
                            <label for="mc-u{{ $loop->index }}">{{ $u }}</label>
                            <select name="ubicacion[{{ md5($u) }}]" id="mc-u{{ $loop->index }}" class="form-select form-select-sm">
                                <option value="0">Sin ubicación</option>
                                @foreach($destinos as $did => $dnombre)
                                    <option value="{{ $did }}" @selected($id === (int) $did)>{{ $dnombre }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                <div class="small text-muted mt-2">Lo que elijas se guarda al cargar. Si falta una ubicación, créala antes en Helpdesk.</div>
            </details>
        </x-panel>
        @endif

        <x-panel :relleno="false">
            <div class="px-3 pt-3 pb-2 d-flex flex-wrap justify-content-between gap-2">
                <div class="mc-tabs">
                    @foreach($grupos as $k => $texto)
                        <a href="{{ route('inventario.migracion.cargar', ['grupo' => $k]) }}" class="{{ $grupo === $k ? 'on' : '' }}">{{ $texto }}<b>{{ $conteos[$k] }}</b></a>
                    @endforeach
                </div>
                <input type="search" id="mc-buscar" class="form-control form-control-sm" placeholder="Buscar en esta lista…" aria-label="Buscar en esta lista" style="width:220px">
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 mc-tabla">
                    <thead class="table-light">
                        <tr><th></th><th>Equipo</th><th>Estado</th><th>Último reporte</th><th>Usuario</th><th>Ubicación en el viejo</th><th>Revisar</th></tr>
                    </thead>
                    <tbody>
                    @forelse($filas as $f)
                        @php $e = $f->equipo; [$etq, $ico, $color] = $estados[$e->estado]; @endphp
                        <tr data-avisos="{{ count($f->avisos) }}">
                            <td><input type="checkbox" class="form-check-input mc-uno" name="equipos[]" value="{{ $e->id }}" aria-label="Cargar {{ $e->nombre }}"></td>
                            <td>
                                <a href="{{ $origen->urlEquipo($e->origen_id) }}" target="_blank" rel="noopener" class="fw-semibold text-decoration-none">{{ $e->nombre }}</a>
                                <span class="sub">{{ $f->serial ?: 'sin serial útil' }}{{ $f->marca ? ' · ' . $f->marca : '' }}</span>
                            </td>
                            <td><span class="mc-chip" style="--mc-c:{{ $color }}"><i class="bi {{ $ico }}"></i>{{ $etq }}</span></td>
                            <td>{{ $e->ultimo_reporte_origen?->format('d/m/Y') ?? 'sin agente' }}</td>
                            <td>
                                {{ $e->usuario_origen ?: '—' }}
                                <span class="sub">{{ $f->usuario ? 'está en Helpdesk' : 'va sin usuario' }}</span>
                            </td>
                            <td class="text-muted">{{ $e->ubicacion ?: '—' }}</td>
                            <td>
                                @foreach($f->avisos as $a)<span class="mc-ojo"><i class="bi bi-exclamation-triangle"></i> {{ $a }}</span>@endforeach
                                @if($f->relleno)<span class="sub">Serial «{{ $f->relleno }}»: va vacío</span>@endif
                                @if($f->faltan)<span class="sub">Se crea en Helpdesk: {{ implode(', ', $f->faltan) }}</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-vacio icono="bi-check2-circle">No queda nada por cargar en este grupo.</x-vacio></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($filas->isNotEmpty())
            <div class="mc-pie">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="mc-marcar">Marcar hasta {{ $maximo }} sin advertencias</button>
                <button type="button" class="btn btn-link btn-sm" id="mc-limpiar">Quitar marcas</button>
                <div class="mc-avance" id="mc-avance" hidden>
                    <div class="progress" role="progressbar" aria-label="Avance de la carga"><div class="progress-bar" style="width:0"></div></div>
                </div>
                <a href="{{ request()->fullUrl() }}" class="btn btn-outline-secondary btn-sm" id="mc-otra" hidden><i class="bi bi-arrow-clockwise me-1"></i>Actualizar la lista</a>
                <span class="small text-muted ms-auto" id="mc-cuenta" aria-live="polite">Ninguno marcado</span>
                <button class="btn btn-primary btn-sm" id="mc-enviar" disabled data-bloqueado="{{ $falta ? 1 : 0 }}"><i class="bi bi-cloud-upload me-1"></i>Cargar a Helpdesk</button>
            </div>
            @endif
        </x-panel>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('mc-form');
    const enviar = document.getElementById('mc-enviar');
    if (!form || !enviar) return;
    const maximo = Number(form.dataset.maximo);
    const cuenta = document.getElementById('mc-cuenta');
    const todos  = Array.from(form.querySelectorAll('.mc-uno'));
    const marcados = () => todos.filter(c => c.checked && !c.disabled).length;
    let cargando = false;

    function pintar() {
        if (cargando) return;
        const n = marcados();
        cuenta.textContent = n === 0 ? 'Ninguno marcado'
            : n + (n === 1 ? ' marcado' : ' marcados') + (n > maximo ? ': el máximo por vez es ' + maximo : '');
        enviar.disabled = enviar.dataset.bloqueado === '1' || n === 0 || n > maximo;
    }
    form.addEventListener('change', pintar);

    document.getElementById('mc-marcar').addEventListener('click', function () {
        todos.forEach(c => c.checked = false);
        todos.filter(c => { if (c.disabled) return false; const tr = c.closest('tr'); return !tr.hidden && tr.dataset.avisos === '0'; })
             .slice(0, maximo).forEach(c => c.checked = true);
        pintar();
    });
    document.getElementById('mc-limpiar').addEventListener('click', function () {
        todos.forEach(c => c.checked = false);
        pintar();
    });

    const buscar = document.getElementById('mc-buscar');
    buscar.addEventListener('input', function () {
        const q = buscar.value.trim().toLowerCase();
        todos.forEach(c => { const tr = c.closest('tr'); tr.hidden = q !== '' && !tr.textContent.toLowerCase().includes(q); });
    });
    buscar.addEventListener('keydown', ev => { if (ev.key === 'Enter') ev.preventDefault(); });

    // Se manda en tandas: un solo envío con todos pasaba del minuto y nginx lo cortaba (504).
    const avance = document.getElementById('mc-avance');
    const barra  = avance.querySelector('.progress-bar');
    const boton  = enviar.innerHTML;
    const equipos = n => n + (n === 1 ? ' equipo' : ' equipos');

    async function mandar(tanda, inicio) {
        const datos = new FormData();
        datos.append('_token', form.querySelector('[name=_token]').value);
        tanda.forEach(c => datos.append('equipos[]', c.value));
        if (inicio) {
            datos.append('inicio', '1');
            form.querySelectorAll('select[name^="ubicacion"]').forEach(s => datos.append(s.name, s.value));
        }
        const resp = await fetch(form.action, { method: 'POST', body: datos, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (resp.status === 401 || resp.status === 419) throw new Error('Tu sesión de VTI venció: recarga la página.');
        if (!resp.ok) throw new Error('El servidor respondió HTTP ' + resp.status + '.');
        return resp.json();
    }

    // El resultado de cada equipo queda en su fila.
    function anotar(c, clase, texto) {
        const celda = c.closest('tr').lastElementChild;
        celda.querySelectorAll('.mc-ya, .mc-mal').forEach(x => x.remove());
        const s = document.createElement('span');
        s.className = clase;
        s.textContent = texto;
        celda.prepend(s);
    }

    const avisarSalida = ev => { ev.preventDefault(); ev.returnValue = ''; };

    form.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (cargando) return;
        let cola = todos.filter(c => c.checked && !c.disabled);
        const total = cola.length;
        if (!total || total > maximo) return;
        if (!confirm('¿Crear ' + equipos(total) + ' en Helpdesk? Quedan a tu nombre en el historial.')) return;

        cargando = true;
        const libres = todos.filter(c => !c.disabled);
        libres.forEach(c => c.disabled = true);
        enviar.disabled = true;
        enviar.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Cargando…';
        barra.style.width = '0';
        avance.hidden = false;
        window.addEventListener('beforeunload', avisarSalida);

        let listos = 0, malos = 0, motivo = null, inicio = true;
        const sinCatalogo = new Set();
        while (cola.length && !motivo) {
            cuenta.textContent = 'Cargando ' + (total - cola.length) + ' de ' + total + '… no cierres esta página';
            try {
                const r = await mandar(cola.slice(0, Number(form.dataset.tanda)), inicio);
                inicio = false;
                const antes = cola.length;
                cola = cola.filter(c => {
                    if (r.ok.includes(Number(c.value))) {
                        listos++;
                        c.checked = false;
                        c.dataset.hecho = '1';
                        c.closest('tr').classList.add('mc-hecho');
                        anotar(c, 'mc-ya', 'Cargado en Helpdesk');
                        return false;
                    }
                    if (r.errores[c.value]) { malos++; anotar(c, 'mc-mal', 'No se cargó: ' + r.errores[c.value]); return false; }
                    return true;
                });
                r.sinCatalogo.forEach(x => sinCatalogo.add(x));
                motivo = r.detener || (cola.length === antes ? 'GLPI no alcanzó a responder.' : null);
            } catch (err) {
                motivo = err instanceof TypeError ? 'Se perdió la conexión con VTI.' : err.message;
            }
            barra.style.width = Math.round((total - cola.length) * 100 / total) + '%';
        }

        window.removeEventListener('beforeunload', avisarSalida);
        cargando = false;
        libres.forEach(c => c.disabled = c.dataset.hecho === '1');
        enviar.innerHTML = boton;
        avance.hidden = true;
        document.getElementById('mc-otra').hidden = false;
        pintar();

        let texto = (listos ? equipos(listos) : 'Ningún equipo') + (listos <= 1 ? ' quedó cargado' : ' quedaron cargados') + ' en Helpdesk.';
        if (malos) texto += ' ' + malos + (malos === 1 ? ' no se pudo' : ' no se pudieron') + ' cargar: el motivo está en su fila.';
        if (sinCatalogo.size) texto += ' Sin estos datos, que tu perfil no pudo crear: ' + Array.from(sinCatalogo).join(', ') + '.';
        if (motivo) texto += ' La carga se detuvo y faltaron ' + cola.length + ': ' + motivo + ' Actualiza la lista antes de seguir; lo ya cargado no se repite.';
        window.vtiAviso(texto, motivo ? 'error' : (malos || sinCatalogo.size ? 'aviso' : 'exito'));
    });
    pintar();
})();
</script>
@endpush
