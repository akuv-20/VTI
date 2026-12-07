@extends('layouts.app')

@section('content')
<style>
    .lic-kpi { border:0; border-radius:.75rem; padding:.85rem 1rem; background:var(--vti-superficie, #fff); box-shadow:0 1px 3px rgba(15,23,42,.08);
               cursor:pointer; transition:transform .12s, box-shadow .12s; border-left:4px solid var(--c, #94a3b8); height:100%; }
    .lic-kpi:hover { transform:translateY(-1px); box-shadow:0 4px 10px rgba(15,23,42,.1); }
    .lic-kpi.activo { outline:2px solid var(--c); }
    .lic-kpi .n { font-size:1.7rem; font-weight:700; line-height:1; color:var(--vti-tinta, #0f172a); }
    .lic-kpi .t { font-size:.78rem; color:var(--vti-suave, #64748b); text-transform:uppercase; letter-spacing:.03em; }
    .lic-tabla td { vertical-align:middle; }
    .lic-tabla tbody tr { cursor:pointer; }
    .lic-prod { font-size:.78rem; color:var(--vti-suave, #64748b); }
    .lic-barra { height:.35rem; background:var(--vti-borde, #e2e8f0); border-radius:1rem; overflow:hidden; min-width:6rem; }
    .lic-barra > span { display:block; height:100%; border-radius:1rem; }
    .lic-dias { font-size:.75rem; color:var(--vti-suave, #64748b); white-space:nowrap; }
    .lic-vacio { padding:3rem 1rem; text-align:center; color:var(--vti-suave, #64748b); }
    .lic-vacio > i { font-size:2.5rem; color:#cbd5e1; }
</style>

@php
    $colores = ['vencida' => '#dc2626', 'por_vencer' => '#d97706', 'vigente' => '#16a34a', 'perpetua' => '#64748b'];
    $estados = \App\Services\LicenciasGlpi::ESTADOS;
@endphp

<div class="container-fluid vti-page">
    <div class="vti-page-header mb-3 d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
            <h4 class="mb-0"><i class="bi bi-key-fill me-2 text-primary"></i>Licencias</h4>
            <small class="text-muted">Licencias compradas, guardadas en el GLPI de Unifrutti.</small>
        </div>
        <a href="{{ route('licencias.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nueva licencia</a>
    </div>

    @if(!$puedeEscribir)
        <div class="alert alert-light border small py-2">
            <i class="bi bi-info-circle me-1"></i>
            Para registrar o modificar licencias se necesita tu token personal de GLPI; te lo pediremos al pulsar «Nueva licencia».
        </div>
    @endif

    <div class="row g-2 mb-3">
        <div class="col-6 col-md">
            <div class="lic-kpi" data-filtro="" style="--c:var(--vti-marca)">
                <div class="n">{{ $resumen['total'] }}</div><div class="t">Licencias</div>
            </div>
        </div>
        @foreach(['vigente', 'por_vencer', 'vencida', 'perpetua'] as $e)
            <div class="col-6 col-md">
                <div class="lic-kpi" data-filtro="{{ $e }}" style="--c:{{ $colores[$e] }}">
                    <div class="n">{{ $resumen[$e] }}</div><div class="t">{{ $estados[$e][0] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    @if($resumen['proxima'])
        @php $p = $resumen['proxima']; @endphp
        <div class="alert {{ $p['estado'] === 'por_vencer' ? 'alert-warning' : 'alert-light border' }} py-2 small d-flex align-items-center gap-2">
            <i class="bi bi-calendar-event"></i>
            <span>Próximo vencimiento: <a href="{{ route('licencias.show', $p['id']) }}" class="fw-semibold">{{ $p['nombre'] }}</a>
                el {{ \Illuminate\Support\Carbon::parse($p['vence'])->format('d-m-Y') }}
                ({{ $p['dias'] === 0 ? 'hoy' : 'en ' . $p['dias'] . ' ' . ($p['dias'] === 1 ? 'día' : 'días') }}).</span>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white border-bottom py-2 d-flex flex-wrap gap-2 align-items-center">
            <input type="search" id="lic-buscar" class="form-control form-control-sm" style="max-width:18rem" placeholder="Buscar nombre, producto, clave, proveedor…">
            <select id="lic-fabricante" class="form-select form-select-sm" style="max-width:14rem">
                <option value="">Todos los fabricantes</option>
                @foreach($fabricantes as $f)
                    <option value="{{ $f }}">{{ $f }}</option>
                @endforeach
            </select>
            @if($ubicaciones->isNotEmpty())
                <select id="lic-ubicacion" class="form-select form-select-sm" style="max-width:16rem">
                    <option value="">Todas las ubicaciones</option>
                    @foreach($ubicaciones as $u)
                        <option value="{{ $u }}">{{ $u }}</option>
                    @endforeach
                </select>
            @endif
            <span class="ms-auto small text-muted" id="lic-cuenta"></span>
        </div>

        @if($licencias->isEmpty())
            <div class="lic-vacio">
                <i class="bi bi-key"></i>
                <p class="mt-2 mb-3">Aún no hay licencias registradas en GLPI.</p>
                <a href="{{ route('licencias.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Registrar la primera</a>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0 lic-tabla">
                    <thead class="table-light small">
                        <tr>
                            <th>Licencia</th>
                            <th>Fabricante</th>
                            <th>Ubicación</th>
                            <th class="text-end">Cantidad</th>
                            <th>Tipo</th>
                            <th>Inicio</th>
                            <th>Vencimiento</th>
                            <th style="min-width:9rem">Período</th>
                            <th>Estado</th>
                            <th class="text-center"><i class="bi bi-paperclip" title="Documentos"></i></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($licencias as $l)
                            <tr data-href="{{ route('licencias.show', $l['id']) }}"
                                data-estado="{{ $l['estado'] }}"
                                data-fabricante="{{ $l['fabricante'] }}"
                                data-ubicacion="{{ $l['ubicacion_ruta'] }}"
                                data-texto="{{ mb_strtolower(implode(' ', array_filter([$l['nombre'], $l['producto'], $l['fabricante'], $l['serial'], $l['contrato'], $l['proveedor'], $l['tipo'], $l['ubicacion_ruta']]))) }}">
                                <td>
                                    <div class="fw-semibold">{{ $l['nombre'] }}</div>
                                    @if($l['producto'] && $l['producto'] !== $l['nombre'])
                                        <div class="lic-prod">{{ $l['producto'] }}</div>
                                    @endif
                                </td>
                                <td>{{ $l['fabricante'] ?? '—' }}</td>
                                <td title="{{ $l['ubicacion_ruta'] }}">{{ $l['ubicacion'] ?? '—' }}</td>
                                <td class="text-end fw-semibold">{{ number_format($l['cantidad'], 0, ',', '.') }}</td>
                                <td>{{ $l['tipo'] ?? '—' }}</td>
                                <td class="text-nowrap">{{ $l['inicio'] ? \Illuminate\Support\Carbon::parse($l['inicio'])->format('d-m-Y') : '—' }}</td>
                                <td class="text-nowrap">
                                    {{ $l['vence'] ? \Illuminate\Support\Carbon::parse($l['vence'])->format('d-m-Y') : '—' }}
                                    @if($l['meses'])<div class="lic-dias">{{ $l['meses'] % 12 === 0 ? ($l['meses'] / 12) . ' ' . ($l['meses'] === 12 ? 'año' : 'años') : $l['meses'] . ' meses' }}</div>@endif
                                </td>
                                <td>
                                    @if($l['avance'] !== null)
                                        <div class="lic-barra"><span style="width:{{ $l['avance'] }}%; background:{{ $colores[$l['estado']] }}"></span></div>
                                        <div class="lic-dias mt-1">
                                            @if($l['dias'] < 0) venció hace {{ abs($l['dias']) }} {{ abs($l['dias']) === 1 ? 'día' : 'días' }}
                                            @elseif($l['dias'] === 0) vence hoy
                                            @else quedan {{ $l['dias'] }} {{ $l['dias'] === 1 ? 'día' : 'días' }}
                                            @endif
                                        </div>
                                    @elseif($l['dias'] !== null)
                                        <div class="lic-dias">{{ $l['dias'] < 0 ? 'venció hace ' . abs($l['dias']) . ' días' : 'quedan ' . $l['dias'] . ' días' }}</div>
                                    @else
                                        <span class="lic-dias">—</span>
                                    @endif
                                </td>
                                <td><span class="badge text-bg-{{ $estados[$l['estado']][1] }}">{{ $estados[$l['estado']][0] }}</span></td>
                                <td class="text-center small text-muted">{{ $l['n_documentos'] ?: '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
(() => {
    const filas  = [...document.querySelectorAll('.lic-tabla tbody tr')];
    const kpis   = [...document.querySelectorAll('.lic-kpi')];
    const buscar = document.getElementById('lic-buscar');
    const fab    = document.getElementById('lic-fabricante');
    const ubic   = document.getElementById('lic-ubicacion');
    const cuenta = document.getElementById('lic-cuenta');
    let estado = '';

    function filtrar() {
        const t = buscar.value.trim().toLowerCase();
        let n = 0;
        filas.forEach(f => {
            const ok = (!estado || f.dataset.estado === estado)
                    && (!fab.value || f.dataset.fabricante === fab.value)
                    && (!ubic || !ubic.value || f.dataset.ubicacion === ubic.value)
                    && (!t || f.dataset.texto.includes(t));
            f.hidden = !ok;
            if (ok) n++;
        });
        kpis.forEach(k => k.classList.toggle('activo', !!estado && k.dataset.filtro === estado));
        cuenta.textContent = filas.length ? `${n} de ${filas.length}` : '';
    }

    kpis.forEach(k => k.addEventListener('click', () => { estado = estado === k.dataset.filtro ? '' : k.dataset.filtro; filtrar(); }));
    buscar.addEventListener('input', filtrar);
    fab.addEventListener('change', filtrar);
    ubic?.addEventListener('change', filtrar);
    filas.forEach(f => f.addEventListener('click', () => location.href = f.dataset.href));
    filtrar();
})();
</script>
@endpush
@endsection
