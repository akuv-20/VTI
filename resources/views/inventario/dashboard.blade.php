@extends('layouts.app')

@section('content')
<style>
    .kpi-card { color:inherit; transition:box-shadow .12s, transform .08s; }
    .kpi-card:hover { box-shadow:0 4px 16px rgba(0,0,0,.12); transform:translateY(-2px); color:inherit; }
</style>
<div class="container-fluid vti-page">

    <div class="vti-page-header mb-3">
        <h4 class="d-flex align-items-center gap-2 flex-wrap">
            <span><i class="bi bi-speedometer2 me-2" style="color:{{ $dom?->color() ?? 'var(--vti-marca)' }}"></i>Salud del Inventario</span>
        </h4>
        <small class="text-muted">
            Desde {{ collect(\App\Services\FuenteGlpi::todas())->map->label()->implode(' y ') }} (se relee cada 5 minutos)
            &nbsp;·&nbsp; {{ now(\App\Support\ZonaHoraria::actual())->format('d/m/Y H:i') }}
        </small>
    </div>

    @include('inventario._filtro_dominio', ['ruta' => 'inventario.todos.dashboard'])

    @foreach($erroresGlpi as $glpiLabel => $glpiError)
        <div class="mb-3 px-3 py-2 rounded-3 small" style="background:var(--vti-p-rojo, #fee2e2);color:var(--vti-p-rojo-tx, #991b1b);border:1px solid var(--vti-p-rojo-bd, #fca5a5)">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            No se pudo leer <strong>{{ $glpiLabel }}</strong>: sus equipos no se cuentan.
            <span class="opacity-75">({{ \Illuminate\Support\Str::limit($glpiError, 140) }})</span>
        </div>
    @endforeach

    {{-- ── KPIs ── --}}
    <div class="row g-3 mb-4">
        @php
        $kpis = [
            ['label'=>'Equipos Activos',      'value'=>$totalEquipos,    'icon'=>'bi-display-fill',          'bg'=>'var(--vti-marca-suave)','ic'=>'var(--vti-marca)', 'params'=>[]],
            ['label'=>'Sin Usuario',           'value'=>$sinUsuario,      'icon'=>'bi-person-x-fill',         'bg'=>'#fef3c7','ic'=>'#d97706', 'params'=>['filtro'=>'sin_usuario']],
            ['label'=>'Sin Ubicación',         'value'=>$sinUbicacion,    'icon'=>'bi-geo-alt',               'bg'=>'#fef3c7','ic'=>'#d97706', 'params'=>['filtro'=>'sin_ubicacion']],
            ['label'=>'Sin Agente',            'value'=>$sinAgente,       'icon'=>'bi-plugin',                'bg'=>'#fee2e2','ic'=>'#dc2626', 'params'=>['sin_agente'=>1]],
            ['label'=>"Agente Inactivo +{$diasAgente}d",  'value'=>$agenteInactivo,  'icon'=>'bi-wifi-off',              'bg'=>'#fee2e2','ic'=>'#dc2626', 'params'=>['agente_inactivo'=>1]],
            ['label'=>'Duplicados por Serial', 'value'=>$cantDuplicados,  'icon'=>'bi-copy',                  'bg'=>'#fee2e2','ic'=>'#dc2626', 'params'=>['duplicados'=>1]],
            ['label'=>'Sin '.($antivirusNombre ?: 'Antivirus'), 'value'=>$sinAntivirus, 'icon'=>'bi-shield-x', 'bg'=>'#fef3c7','ic'=>'#d97706', 'params'=>['filtro'=>'sin_antivirus']],
        ];
        if ($enRetiro) {
            $kpis[] = ['label'=>'Por migrar a Helpdesk', 'value'=>$porMigrar, 'icon'=>'bi-box-arrow-right', 'bg'=>'#ede9fe','ic'=>'#7c3aed', 'params'=>['filtro'=>'por_migrar']];
        }
        @endphp
        @foreach($kpis as $k)
        <div class="col-6 col-md-4 col-xl-3">
            <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], $k['params'])) }}"
               class="card border-0 shadow-sm rounded-3 h-100 text-decoration-none kpi-card"
               style="border-left: 4px solid {{ $k['ic'] }} !important;"
               title="Ver equipos: {{ $k['label'] }}">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0"
                         style="width:48px;height:48px;background:color-mix(in srgb, {{ $k['ic'] }} 14%, transparent)">
                        <i class="bi {{ $k['icon'] }}" style="font-size:1.4rem;color:{{ $k['ic'] }}"></i>
                    </div>
                    <div>
                        <div class="fw-bold" style="font-size:1.6rem;line-height:1;color:{{ $k['ic'] }}">{{ number_format($k['value']) }}</div>
                        <div class="text-muted" style="font-size:.75rem;margin-top:2px">{{ $k['label'] }}</div>
                    </div>
                </div>
            </a>
        </div>
        @endforeach
    </div>

    {{-- ── Fila gráficos ── --}}
    <div class="row g-3 mb-4">

        {{-- Torta SO --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-white fw-semibold border-bottom py-2">
                    <i class="bi bi-pie-chart-fill me-1 text-primary"></i> Distribución por Sistema Operativo
                </div>
                <div class="card-body d-flex flex-column">
                    <div style="height:220px;position:relative">
                        <canvas id="chartSO"></canvas>
                    </div>
                    <div class="mt-3" style="font-size:.78rem">
                        @foreach($porSO as $so)
                        @php $pct = $totalConSO > 0 ? round($so->total * 100 / $totalConSO, 1) : 0; @endphp
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                            <span class="text-truncate" style="max-width:170px" title="{{ $so->name }}">{{ $so->name }}</span>
                            <span class="d-inline-flex align-items-center gap-2 ms-2">
                                <span class="fw-semibold">{{ $so->total }} <span class="text-muted">({{ $pct }}%)</span></span>
                                <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], ['so' => $so->name])) }}"
                                   class="btn btn-outline-secondary btn-sm py-0 px-1"
                                   title="Ver equipos con {{ $so->name }}"
                                   style="font-size:.7rem;line-height:1.4">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                            </span>
                        </div>
                        @endforeach
                        @if($sinSO > 0)
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom text-muted">
                            <span><i class="bi bi-question-circle me-1"></i>Sin sistema operativo</span>
                            <span class="fw-semibold">{{ $sinSO }}</span>
                        </div>
                        @endif
                        <div class="d-flex justify-content-between py-1 fw-bold" style="border-top:2px solid var(--vti-borde, #e2e8f0)">
                            <span>Total</span>
                            <span>{{ number_format($totalEquipos) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Versiones del agente GLPI y de FortiClient: solo listados --}}
        <div class="col-lg-4 d-flex flex-column gap-3">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white fw-semibold border-bottom py-2">
                    <i class="bi bi-hdd-network me-1 text-success"></i> Versiones del Agente GLPI
                </div>
                <div class="card-body d-flex flex-column">
                    <div style="font-size:.78rem">
                        @foreach($porVersionAgente->sortByDesc('version') as $va)
                        @php $esLatest = in_array($va->version, $versionesUltimas, true); @endphp
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                            <span>
                                v{{ $va->version }}
                                @if($esLatest)
                                    <span class="badge text-bg-success ms-1" style="font-size:.65rem">última</span>
                                @else
                                    <span class="badge text-bg-warning ms-1" style="font-size:.65rem">desactualizado</span>
                                @endif
                            </span>
                            <span class="d-inline-flex align-items-center gap-2">
                                <span class="fw-semibold">{{ $va->total }}</span>
                                <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], ['version_agente' => $va->version])) }}"
                                   class="btn btn-outline-secondary btn-sm py-0 px-1"
                                   title="Ver equipos con agente v{{ $va->version }}"
                                   style="font-size:.7rem;line-height:1.4">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                            </span>
                        </div>
                        @endforeach
                        @if($sinAgente > 0)
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom text-muted">
                            <span><i class="bi bi-plugin me-1"></i>Sin agente</span>
                            <span class="d-inline-flex align-items-center gap-2">
                                <span class="fw-semibold">{{ $sinAgente }}</span>
                                <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], ['sin_agente' => 1])) }}"
                                   class="btn btn-outline-secondary btn-sm py-0 px-1"
                                   title="Ver equipos sin agente" style="font-size:.7rem;line-height:1.4">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                            </span>
                        </div>
                        @endif
                        <div class="d-flex justify-content-between py-1 fw-bold" style="border-top:2px solid var(--vti-borde, #e2e8f0)">
                            <span>Total</span>
                            <span>{{ number_format($totalEquipos) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white fw-semibold border-bottom py-2">
                    <i class="bi bi-shield-lock me-1" style="color:#dc2626"></i> Versiones FortiClient
                </div>
                <div class="card-body d-flex flex-column">
                    <div style="font-size:.78rem">
                        @foreach($porVersionForti as $fv)
                        @php [$fEtiqueta, $fEstilo] = \App\Services\InventarioGlpi::ESTADOS_FORTI[\App\Services\InventarioGlpi::estadoForti($fv->producto, $fv->version, $fortiMaximas)]; @endphp
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                            <span>
                                {{ $fv->version }}
                                @if($fv->producto === 'FortiClient VPN')<span class="text-muted" style="font-size:.7rem">VPN</span>@endif
                                <span class="badge ms-1 border" style="font-size:.65rem;{{ $fEstilo }}">{{ $fEtiqueta }}</span>
                            </span>
                            <span class="d-inline-flex align-items-center gap-2">
                                <span class="fw-semibold">{{ $fv->total }}</span>
                                <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], ['forticlient' => $fv->producto . '|' . $fv->version])) }}"
                                   class="btn btn-outline-secondary btn-sm py-0 px-1"
                                   title="Ver equipos con {{ $fv->producto }} {{ $fv->version }}"
                                   style="font-size:.7rem;line-height:1.4">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                            </span>
                        </div>
                        @endforeach
                        @if($sinForti > 0)
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom text-muted">
                            <span><i class="bi bi-shield-slash me-1"></i>Sin FortiClient</span>
                            <span class="d-inline-flex align-items-center gap-2">
                                <span class="fw-semibold">{{ $sinForti }}</span>
                                <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], ['forticlient' => 'sin'])) }}"
                                   class="btn btn-outline-secondary btn-sm py-0 px-1"
                                   title="Ver equipos sin FortiClient" style="font-size:.7rem;line-height:1.4">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                            </span>
                        </div>
                        @endif
                        <div class="d-flex justify-content-between py-1 fw-bold" style="border-top:2px solid var(--vti-borde, #e2e8f0)">
                            <span>Total</span>
                            <span>{{ number_format($totalEquipos) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Barras por ubicación --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-white fw-semibold border-bottom py-2">
                    <i class="bi bi-geo-alt-fill me-1 text-danger"></i> Top 10 Ubicaciones
                </div>
                <div class="card-body d-flex flex-column">
                    <div style="height:220px;position:relative">
                        <canvas id="chartUbicacion"></canvas>
                    </div>
                    <div class="mt-3" style="font-size:.78rem">
                        @foreach($porUbicacion as $ub)
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                            <span class="text-truncate" style="max-width:170px" title="{{ $ub->ubicacion }}">{{ $ub->ubicacion }}</span>
                            <span class="d-inline-flex align-items-center gap-2 ms-2">
                                <span class="fw-semibold">{{ $ub->total }}</span>
                                <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], ['ubicacion' => $ub->ubicacion])) }}"
                                   class="btn btn-outline-secondary btn-sm py-0 px-1"
                                   title="Ver equipos en {{ $ub->ubicacion }}"
                                   style="font-size:.7rem;line-height:1.4">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                            </span>
                        </div>
                        @endforeach
                        @php $otrasUbic = $totalEquipos - $sinUbicacion - $porUbicacion->sum('total'); @endphp
                        @if($otrasUbic > 0)
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom text-muted">
                            <span><i class="bi bi-three-dots me-1"></i>Otras ubicaciones</span>
                            <span class="fw-semibold">{{ $otrasUbic }}</span>
                        </div>
                        @endif
                        @if($sinUbicacion > 0)
                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom text-muted">
                            <span><i class="bi bi-geo me-1"></i>Sin ubicación</span>
                            <span class="d-inline-flex align-items-center gap-2">
                                <span class="fw-semibold">{{ $sinUbicacion }}</span>
                                <a href="{{ route('inventario.todos.equipos', array_merge(['dominio' => $dominioSel], ['filtro' => 'sin_ubicacion'])) }}"
                                   class="btn btn-outline-secondary btn-sm py-0 px-1"
                                   title="Ver equipos sin ubicación" style="font-size:.7rem;line-height:1.4">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </a>
                            </span>
                        </div>
                        @endif
                        <div class="d-flex justify-content-between py-1 fw-bold" style="border-top:2px solid var(--vti-borde, #e2e8f0)">
                            <span>Total</span>
                            <span>{{ number_format($totalEquipos) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    {{-- ── Correcciones: duplicados a depurar ── --}}
    <div class="d-flex align-items-center gap-2 mb-2 mt-1">
        <h5 class="mb-0 fw-bold" style="font-size:1.05rem">
            <i class="bi bi-tools me-2 text-warning"></i>Correcciones
        </h5>
        <small class="text-muted">Equipos duplicados para revisar y depurar en GLPI</small>
    </div>

    {{-- Recambios: mismo código antes del guion (VPL156-2303 y VPL156-2603) --}}
    <div class="row g-3 mb-3">
        <div class="col-12">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Duplicados por código de recambio (antes del guion)',
                'icono'   => 'bi-arrow-repeat',
                'color'   => 'secondary',
                'columnas'=> ['Código', 'Cant.', 'Equipos → usuario'],
                'filas'   => $dupPrefijo->map(fn($r) => [$r->prefijo, $r->total, $r->equipos]),
            ])
        </div>
    </div>

    <div class="row g-3 mb-3">
        {{-- Por nombre de equipo exacto --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Duplicados por nombre de equipo',
                'icono'   => 'bi-input-cursor-text',
                'color'   => 'danger',
                'columnas'=> ['Nombre', 'Cant.'],
                'filas'   => $dupNombre->map(fn($r) => [$r->name, $r->total]),
            ])
        </div>

        {{-- Por usuario asignado --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Duplicados por usuario asignado',
                'icono'   => 'bi-people-fill',
                'color'   => 'warning',
                'columnas'=> ['Usuario', 'Cant.', 'Equipos'],
                'filas'   => $dupUsuario->map(fn($r) => [trim($r->usuario) ?: '—', $r->total, $r->equipos]),
            ])
        </div>
    </div>

    <div class="row g-3 mb-4">
        {{-- Por usuario alternativo (contact) --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Duplicados por usuario alternativo (contact)',
                'icono'   => 'bi-person-vcard',
                'color'   => 'warning',
                'columnas'=> ['Usuario alternativo', 'Cant.', 'Equipos'],
                'filas'   => $dupContact->map(fn($r) => [$r->contact, $r->total, $r->equipos]),
            ])
        </div>
    </div>

    {{-- ── Fila tablas alertas ── --}}
    <div class="row g-3 mb-4">

        {{-- Inactivos --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => "Equipos sin comunicación +{$diasAgente} días",
                'icono'   => 'bi-wifi-off',
                'color'   => 'danger',
                'columnas'=> ['Equipo','Usuario','Ubicación','Último contacto','Ver. agente'],
                'filas'   => $inactivos->map(fn($r) => [
                    $r->equipo,
                    trim($r->usuario) ?: '—',
                    $r->ubicacion ?? '—',
                    \Carbon\Carbon::parse($r->last_contact)->format('d/m/Y'),
                    'v'.$r->version,
                ]),
            ])
        </div>

        {{-- Sin usuario --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Equipos sin usuario asignado',
                'icono'   => 'bi-person-x-fill',
                'color'   => 'warning',
                'columnas'=> ['Equipo','Serial','Ubicación','Última modificación'],
                'filas'   => $sinUsuarioLista->map(fn($r) => [
                    $r->equipo,
                    $r->serial ?: '—',
                    $r->ubicacion ?? '—',
                    $r->date_mod ? \Carbon\Carbon::parse($r->date_mod)->format('d/m/Y') : '—',
                ]),
            ])
        </div>

    </div>

    <div class="row g-3 mb-4">

        {{-- Sin ubicación --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Equipos sin ubicación',
                'icono'   => 'bi-geo-alt',
                'color'   => 'warning',
                'columnas'=> ['Equipo','Serial','Usuario'],
                'filas'   => $sinUbicacionLista->map(fn($r) => [
                    $r->equipo,
                    $r->serial ?: '—',
                    trim($r->usuario) ?: '—',
                ]),
            ])
        </div>

        {{-- Sin agente --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Equipos sin agente GLPI',
                'icono'   => 'bi-plugin',
                'color'   => 'danger',
                'columnas'=> ['Equipo','Serial','Usuario','Ubicación'],
                'filas'   => $sinAgenteLista->map(fn($r) => [
                    $r->equipo,
                    $r->serial ?: '—',
                    trim($r->usuario) ?: '—',
                    $r->ubicacion ?? '—',
                ]),
            ])
        </div>

    </div>

    <div class="row g-3 mb-4">

        {{-- Duplicados --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Equipos duplicados por N° de Serie',
                'icono'   => 'bi-copy',
                'color'   => 'danger',
                'columnas'=> ['Serial','Equipo','Usuario'],
                'filas'   => $duplicadosDetalle->map(fn($r) => [
                    $r->serial,
                    $r->equipo,
                    trim($r->usuario) ?: '—',
                ]),
            ])
        </div>

        {{-- Sin antivirus --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Equipos sin ' . ($antivirusNombre ?: 'antivirus') . ' activo',
                'icono'   => 'bi-shield-x',
                'color'   => 'warning',
                'columnas'=> ['Equipo','Usuario','Ubicación'],
                'filas'   => $sinAntivirusLista->map(fn($r) => [
                    $r->equipo,
                    trim($r->usuario) ?: '—',
                    $r->ubicacion ?? '—',
                ]),
            ])
        </div>

    </div>

    <div class="row g-3 mb-4">

        {{-- Más antiguos --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Top 10 equipos más antiguos',
                'icono'   => 'bi-hourglass-split',
                'color'   => 'secondary',
                'columnas'=> ['Equipo','Marca','Usuario','Fecha creación'],
                'filas'   => $masAntiguos->map(fn($r) => [
                    $r->equipo,
                    $r->marca ?? '—',
                    trim($r->usuario) ?: '—',
                    $r->date_creation ? \Carbon\Carbon::parse($r->date_creation)->format('d/m/Y') : '—',
                ]),
            ])
        </div>

        {{-- Recientes --}}
        <div class="col-lg-6">
            @include('inventario._tabla_alerta', [
                'titulo'  => 'Equipos agregados último mes',
                'icono'   => 'bi-calendar-plus-fill',
                'color'   => 'success',
                'columnas'=> ['Equipo','Marca','Usuario','Fecha ingreso'],
                'filas'   => $recientes->map(fn($r) => [
                    $r->equipo,
                    $r->marca ?? '—',
                    trim($r->usuario) ?: '—',
                    $r->date_creation ? \Carbon\Carbon::parse($r->date_creation)->format('d/m/Y') : '—',
                ]),
            ])
        </div>

    </div>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const COLORS = [
    '#00695a','#16a34a','#d97706','#dc2626','#7c3aed',
    '#0891b2','#be185d','#65a30d','#ea580c','#0f172a',
];

// ── Torta SO ──────────────────────────────────────────────────────────────
const soLabels  = @json($porSO->pluck('name'));
const soData    = @json($porSO->pluck('total'));
new Chart(document.getElementById('chartSO'), {
    type: 'doughnut',
    data: { labels: soLabels, datasets: [{ data: soData, backgroundColor: COLORS, borderWidth: 2 }] },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
    }
});

// ── Barras ubicación ──────────────────────────────────────────────────────
const ubLabels = @json($porUbicacion->pluck('ubicacion'));
const ubData   = @json($porUbicacion->pluck('total'));
new Chart(document.getElementById('chartUbicacion'), {
    type: 'bar',
    data: { labels: ubLabels, datasets: [{ data: ubData, backgroundColor: '#00695a', borderRadius: 4 }] },
    options: {
        indexAxis: 'y',
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { beginAtZero: true, ticks: { precision: 0 } },
            y: { ticks: { font: { size: 10 } } }
        },
    }
});
</script>
@endpush
@endsection
