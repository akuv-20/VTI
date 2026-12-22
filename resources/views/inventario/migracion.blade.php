@extends('layouts.app')

@section('content')
@php
    $origen   = $mig->origen();
    $destino  = $mig->destino();
    $estados  = \App\Models\MigracionGlpiEquipo::ESTADOS;
    $pe       = $resumen['por_estado'];
    $filtros  = [
        'pendientes'    => ['Pendientes',              $resumen['pendientes'],         'bi-hourglass-split'],
        'sin_reporte'   => ['Sin reportar',            $pe['sin_reporte'] ?? 0,        'bi-wifi-off'],
        'migrado'       => ['Migrados',                $resumen['migrados'],           'bi-check-circle'],
        'cargado'       => ['Cargados, falta agente',  $pe['cargado'] ?? 0,            'bi-cloud-check'],
        'sin_usuario'   => ['Migrados sin usuario',    $resumen['sin_usuario'],        'bi-person-dash'],
        'vivo_en_viejo' => ['Registro viejo vivo',     $resumen['vivo_en_viejo'],      'bi-recycle'],
        'baja'          => ['Dados de baja',           $pe['baja'] ?? 0,               'bi-trash3'],
        'no_migrar'     => ['No se migran',            $pe['no_migrar'] ?? 0,          'bi-slash-circle'],
        'todos'         => ['Todos',                   $resumen['base'],               'bi-list-ul'],
    ];
    $chart = [
        'etiquetas' => array_column($semanal, 'semana'),
        'nuevos'    => array_column($semanal, 'nuevos'),
        'acumulado' => array_column($semanal, 'acumulado'),
        'total'     => $resumen['total'],
    ];
@endphp
<style>
/* mg- : migración GLPI */
.mg-hero { display:flex; gap:1.5rem; align-items:center; flex-wrap:wrap; }
.mg-pct { font-family:'Inter Tight', Inter, sans-serif; font-size:3rem; font-weight:800; line-height:1; color:#00695a; }
.mg-barra { flex:1; min-width:260px; }
.mg-barra .bar { height:14px; border-radius:20px; background:var(--vti-borde, #e2e8f0); overflow:hidden; display:flex; }
.mg-barra .bar span { display:block; height:100%; }
.mg-barra small { color:var(--vti-suave, #64748b); }
.mg-tabs { display:flex; flex-wrap:wrap; gap:.35rem; }
.mg-tabs a { text-decoration:none; font-size:.8rem; padding:.3rem .7rem; border-radius:20px; border:1px solid var(--vti-borde, #e2e8f0);
             color:var(--vti-texto, #334155); background:var(--vti-superficie, #fff); white-space:nowrap; }
.mg-tabs a.on { background:#00695a; border-color:#00695a; color:#fff; }
.mg-tabs a b { font-weight:700; margin-left:.25rem; }
.mg-chip { display:inline-flex; align-items:center; gap:.25rem; font-size:.7rem; font-weight:700; padding:1px 8px; border-radius:20px; white-space:nowrap;
           color:var(--mg-c); background:color-mix(in srgb, var(--mg-c) 12%, transparent); border:1px solid color-mix(in srgb, var(--mg-c) 30%, transparent); }
.mg-tabla td { vertical-align:middle; font-size:.82rem; }
.mg-tabla .sub { display:block; color:var(--vti-suave, #64748b); font-size:.72rem; }
.mg-kpis { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:.5rem; }
.mg-aviso { padding:.5rem .8rem; border-radius:10px; font-size:.82rem; margin-bottom:1rem; }
.mg-papelera { display:flex; align-items:center; gap:.7rem; flex-wrap:wrap; padding:.6rem .8rem; border-radius:10px; font-size:.82rem;
               background:var(--vti-p-ambar, #fffbeb); color:var(--vti-p-ambar-tx, #78350f); border:1px solid var(--vti-p-ambar-bd, #fcd34d); }
.mg-papelera > i { font-size:1.1rem; }
.mg-papelera > span { flex:1; min-width:240px; }
.mg-papelera a { color:inherit; font-weight:600; }
.mg-token { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem .8rem; flex:1; }
.mg-token > span { flex:1; min-width:260px; }
.mg-token input { width:280px; }
.mg-token-error { flex-basis:100%; color:var(--vti-p-rojo-tx, #b91c1c); background:var(--vti-p-rojo, #fef2f2);
    border:1px solid var(--vti-p-rojo-bd, #fecaca); border-radius:8px; padding:.45rem .7rem; font-weight:500; }
</style>

<div class="container-fluid vti-page">

    <x-encabezado titulo="Migración GLPI" icono="bi-box-arrow-right">
        <span class="small text-muted align-self-center">
            {{ $origen?->host() ?? '—' }} <i class="bi bi-arrow-right"></i> {{ $destino->host() }}
            @if($sincronizado) · revisado {{ $sincronizado->diffForHumans() }} @endif
        </span>
        @if($origen)
            <a href="{{ route('inventario.migracion.cargar') }}" class="btn btn-primary btn-sm"><i class="bi bi-cloud-upload me-1"></i>Cargar a Helpdesk</a>
            <a href="{{ route('inventario.migracion.ubicaciones') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-geo-alt me-1"></i>Copiar ubicaciones</a>
        @endif
        <form method="POST" action="{{ route('inventario.migracion.sincronizar') }}" class="d-inline">
            @csrf
            <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-clockwise me-1"></i>Revisar ahora</button>
        </form>
    </x-encabezado>

    @if(!$origen)
        <x-vacio icono="bi-check2-all">No hay un GLPI en retiro configurado: la migración terminó. Este módulo ya se puede quitar.</x-vacio>
    @else

    @if($error)
        <div class="mg-aviso" style="background:var(--vti-p-rojo, #fee2e2);color:var(--vti-p-rojo-tx, #991b1b);border:1px solid var(--vti-p-rojo-bd, #fca5a5)">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $error }}. Se muestra lo de la última revisión.
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-xl-7">
            <x-panel class="h-100">
                <div class="mg-hero">
                    <div>
                        <div class="mg-pct">{{ rtrim(rtrim(number_format($resumen['pct'], 1, ',', ''), '0'), ',') }}%</div>
                        <div class="small text-muted">migrado</div>
                    </div>
                    <div class="mg-barra">
                        @php $t = max(1, $resumen['total']); @endphp
                        <div class="bar" role="progressbar" aria-valuenow="{{ $resumen['pct'] }}" aria-valuemin="0" aria-valuemax="100">
                            <span style="width:{{ $resumen['migrados'] * 100 / $t }}%;background:#16a34a" title="Migrados"></span>
                            <span style="width:{{ $resumen['cargados'] * 100 / $t }}%;background:#0284c7" title="Cargados, falta el agente"></span>
                            <span style="width:{{ ($pe['pendiente'] ?? 0) * 100 / $t }}%;background:#f59e0b" title="Pendientes que reportan"></span>
                            <span style="width:{{ ($pe['sin_reporte'] ?? 0) * 100 / $t }}%;background:#ef4444" title="Pendientes sin reportar"></span>
                        </div>
                        <div class="d-flex justify-content-between mt-2">
                            <small><b class="text-body">{{ number_format($resumen['migrados']) }}</b> de {{ number_format($resumen['total']) }} equipos en {{ $destino->label() }}</small>
                            <small>@if($resumen['cargados'])cargados sin agente <b class="text-body">{{ number_format($resumen['cargados']) }}</b> · @endif faltan <b class="text-body">{{ number_format($resumen['pendientes']) }}</b></small>
                        </div>
                        <small class="d-block mt-1">
                            No cuentan {{ $pe['baja'] ?? 0 }} dados de baja ni {{ $resumen['base'] - $resumen['total'] - ($pe['baja'] ?? 0) }} que no se migran
                            o no llevarán agente (etiquetado y los marcados a mano).
                        </small>
                    </div>
                </div>
            </x-panel>
        </div>
        <div class="col-xl-5">
            <x-panel titulo="Avance por semana" icono="bi-graph-up" class="h-100">
                @if($semanal)
                    <div style="height:150px"><canvas id="mg-grafico"></canvas></div>
                @else
                    <x-vacio icono="bi-graph-up">Todavía no hay equipos migrados.</x-vacio>
                @endif
            </x-panel>
        </div>
    </div>

    <div class="mg-kpis mb-3">
        <x-kpi etiqueta="Migrados" :valor="number_format($resumen['migrados'])" tono="exito" icono="bi-check-circle-fill" :href="route('inventario.migracion.index', ['estado' => 'migrado'])" />
        <x-kpi etiqueta="Pendientes que reportan" :valor="number_format($pe['pendiente'] ?? 0)" tono="aviso" icono="bi-hourglass-split" :href="route('inventario.migracion.index', ['estado' => 'pendiente'])" detalle="se pueden migrar ya" />
        <x-kpi etiqueta="Pendientes sin reportar" :valor="number_format($pe['sin_reporte'] ?? 0)" tono="peligro" icono="bi-wifi-off" :href="route('inventario.migracion.index', ['estado' => 'sin_reporte'])" :detalle="'+' . $mig->diasSinReporte() . ' días'" />
        <x-kpi etiqueta="Migrados sin usuario" :valor="number_format($resumen['sin_usuario'])" tono="info" icono="bi-person-dash" :href="route('inventario.migracion.index', ['estado' => 'sin_usuario'])" />
        <x-kpi etiqueta="Registro viejo vivo" :valor="number_format($resumen['vivo_en_viejo'])" tono="neutro" icono="bi-recycle" :href="route('inventario.migracion.index', ['estado' => 'vivo_en_viejo'])" detalle="mandar a la papelera" />
    </div>

    <x-panel :relleno="false">
        <x-slot:acciones>
            <form method="GET" class="d-flex gap-2">
                <input type="hidden" name="estado" value="{{ $estado }}">
                <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="Buscar equipo, serial, usuario…" style="width:240px">
            </form>
        </x-slot:acciones>

        <div class="px-3 pt-3 pb-2">
            <div class="mg-tabs">
                @foreach($filtros as $k => [$texto, $n, $icono])
                    <a href="{{ route('inventario.migracion.index', array_filter(['estado' => $k, 'q' => $q])) }}" class="{{ $estado === $k ? 'on' : '' }}">
                        <i class="bi {{ $icono }}"></i> {{ $texto }}<b>{{ number_format($n) }}</b>
                    </a>
                @endforeach
            </div>
            @if($estado === 'vivo_en_viejo')
                <div class="small text-muted mt-2">
                    Ya están en {{ $destino->label() }}, pero su registro en {{ $origen->host() }} sigue vivo.
                    Al mandarlos a la papelera de allá salen de esta lista; se pueden restaurar desde esa papelera.
                </div>
                @if($resumen['vivo_en_viejo'] > 0)
                <div class="mg-papelera mt-2">
                    @if($papelera === 'sin_config')
                        <i class="bi bi-gear"></i>
                        <span>Para hacerlo desde aquí falta el App-Token de la API de {{ $origen->host() }} en
                            @can('admin')<a href="{{ route('admin.configuracion.index') }}">Admin → Configuración</a>@else Admin → Configuración (pídeselo a un administrador)@endcan,
                            pestaña «BD GLPI».</span>
                    @elseif($papelera === 'sin_token')
                        <i class="bi bi-key"></i>
                        <form method="POST" action="{{ route('inventario.migracion.token') }}" class="mg-token">
                            @csrf
                            <span>Para mandarlos a la papelera desde aquí, pega tu token personal de <b>{{ $origen->host() }}</b>
                                (<a href="{{ $urlViejo }}/front/preference.php" target="_blank" rel="noopener">Mis preferencias</a> → Claves de acceso remoto → Token de API).
                                El borrado queda a tu nombre en el historial de allá.</span>
                            <div class="d-flex gap-2">
                                <input type="password" name="token_viejo" class="form-control form-control-sm @error('token_viejo') is-invalid @enderror" placeholder="Token de API de {{ $origen->host() }}" autocomplete="off" required minlength="20">
                                <button class="btn btn-sm btn-primary text-nowrap">Guardar token</button>
                            </div>
                            @error('token_viejo')
                                <div class="mg-token-error"><i class="bi bi-exclamation-octagon-fill"></i> {{ $message }}</div>
                            @enderror
                        </form>
                    @else
                        <i class="bi bi-trash3"></i>
                        <span>
                            <b>{{ number_format($botables) }}</b> se pueden mandar a la papelera de {{ $origen->host() }} desde aquí.
                            @if($botables < $resumen['vivo_en_viejo'])
                                Los otros {{ $resumen['vivo_en_viejo'] - $botables }} coinciden con Helpdesk solo por el nombre: revísalos en GLPI.
                            @endif
                        </span>
                        @if($botables > 0)
                            <form method="POST" action="{{ route('inventario.migracion.papelera') }}" class="mg-confirmar"
                                  data-pregunta="¿Mandar {{ $botables }} equipos a la papelera de {{ $origen->host() }}? Ya están en {{ $destino->label() }}; se pueden restaurar desde la papelera de allá.">
                                @csrf
                                <input type="hidden" name="todos" value="1">
                                <button class="btn btn-sm btn-danger text-nowrap"><i class="bi bi-trash3 me-1"></i>Mandar los {{ number_format($botables) }} a la papelera</button>
                            </form>
                        @endif
                    @endif
                </div>
                @endif
            @elseif($estado === 'cargado')
                <div class="small text-muted mt-2">
                    Su ficha está en {{ $destino->label() }}, pero todavía no la mantiene un agente: pasan solos a «Migrados» cuando reporte.
                    A los que nunca lo tendrán márcalos «Sin agente»: salen del total y su registro viejo se puede mandar a la papelera.
                </div>
            @elseif($estado === 'sin_usuario')
                <div class="small text-muted mt-2">
                    Migrados que llegaron sin usuario asignado: se pueden asignar en
                    @if(Gate::allows('acceso_inventario_asignacion'))
                        <a href="{{ route('inventario.asignacion.index') }}">Asignación rápida</a>.
                    @else
                        Asignación rápida.
                    @endif
                </div>
            @endif
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0 mg-tabla">
                <thead class="table-light">
                    <tr>
                        <th>Equipo</th>
                        <th>Dominio</th>
                        <th>Usuario en {{ $origen->label() }}</th>
                        <th>Ubicación</th>
                        <th>Último reporte</th>
                        <th>Estado</th>
                        <th>{{ $destino->label() }}</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($filas as $e)
                    @php [$etq, $ico, $color] = $estados[$e->estado]; @endphp
                    <tr>
                        <td>
                            <a href="{{ $origen->urlEquipo($e->origen_id) }}" target="_blank" rel="noopener" class="fw-semibold text-decoration-none"
                               title="Abrir en {{ $origen->host() }}">{{ $e->nombre }}</a>
                            <span class="sub">{{ $e->serial ?: 'sin serial' }}</span>
                        </td>
                        <td>{{ $e->dominio_nombre ?: '—' }}</td>
                        <td>
                            {{ $e->usuario_origen ?: '—' }}
                            @if($e->contact)<span class="sub" title="Nombre de usuario alternativo"><i class="bi bi-person-badge"></i> {{ $e->contact }}</span>@endif
                        </td>
                        <td class="text-muted">{{ $e->ubicacion ?: '—' }}</td>
                        <td>
                            @if($e->ultimo_reporte_origen)
                                <span title="{{ $e->ultimo_reporte_origen->format('d/m/Y H:i') }}">{{ $e->ultimo_reporte_origen->diffForHumans() }}</span>
                            @else
                                <span class="text-muted">nunca</span>
                            @endif
                        </td>
                        <td>
                            <span class="mg-chip" style="--mg-c:{{ $color }}"><i class="bi {{ $ico }}"></i>{{ $etq }}</span>
                            @if($e->estado === 'no_migrar')
                                <span class="sub">{{ $e->decision === 'no_migrar' ? ($e->decision_motivo ?: 'marcado a mano') . ' · ' . $e->decision_por : 'equipo de etiquetado' }}</span>
                            @elseif($e->estado === 'cargado' && $e->noSeMigra())
                                <span class="sub">no llevará agente: {{ $e->decision === 'no_migrar' ? ($e->decision_motivo ?: 'marcado a mano') : 'equipo de etiquetado' }}</span>
                            @elseif($e->estado === 'cargado' && $e->cargado_por)
                                <span class="sub">cargado por {{ $e->cargado_por }}</span>
                            @elseif($e->estado === 'baja')
                                <span class="sub">fuera del viejo desde {{ $e->origen_eliminado_at->format('d/m/Y') }}</span>
                            @endif
                        </td>
                        <td>
                            @if($e->helpdesk_id)
                                <a href="{{ route('inventario.todos.equipos.show', [$destino->clave, $e->helpdesk_id]) }}" class="text-decoration-none">
                                    {{ $e->migrado_at?->format('d/m/Y') ?? 'ver' }}
                                </a>
                                @if((int) $e->helpdesk_users_id === 0)
                                    <span class="sub text-warning-emphasis"><i class="bi bi-person-dash"></i> sin usuario</span>
                                @endif
                                @if($e->cargado_id && $e->cargado_id !== $e->helpdesk_id)
                                    <span class="sub"><i class="bi bi-files"></i> el agente creó otra ficha: revisa la <a href="{{ $destino->urlEquipo($e->cargado_id) }}" target="_blank" rel="noopener">cargada</a></span>
                                @endif
                                @if(!$e->origen_eliminado_at)
                                    <span class="sub"><i class="bi bi-recycle"></i> viejo aún vivo</span>
                                @endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if($papelera === 'lista' && \App\Services\MigracionGlpi::sePuedeBotar($e))
                                <form method="POST" action="{{ route('inventario.migracion.papelera') }}" class="d-inline mg-confirmar"
                                      data-pregunta="¿Mandar {{ $e->nombre }} a la papelera de {{ $origen->host() }}? Ya está en {{ $destino->label() }}.">
                                    @csrf
                                    <input type="hidden" name="equipo" value="{{ $e->id }}">
                                    <button class="btn btn-outline-danger btn-sm" title="Mandar el registro viejo a la papelera de {{ $origen->host() }}">
                                        <i class="bi bi-trash3"></i> Papelera
                                    </button>
                                </form>
                            @elseif($papelera === 'lista' && $e->estado === 'migrado' && !$e->origen_eliminado_at)
                                <span class="sub" title="Sin serial ni UUID: coincide con Helpdesk solo por el nombre">revisar en GLPI</span>
                            @endif
                            @if(!$e->helpdesk_id || $e->estado === 'cargado')
                                @if($e->noSeMigra())
                                    <form method="POST" action="{{ route('inventario.migracion.decision', $e) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="accion" value="{{ $e->decision === 'no_migrar' ? 'limpiar' : 'migrar' }}">
                                        <button class="btn btn-outline-secondary btn-sm" title="Volver a contarlo para la migración">
                                            <i class="bi bi-arrow-counterclockwise"></i> Contar
                                        </button>
                                    </form>
                                @elseif($e->estado !== 'baja')
                                    <form method="POST" action="{{ route('inventario.migracion.decision', $e) }}" class="d-inline mg-no-migrar" data-pregunta="{{ $e->estado === 'cargado' ? "¿Por qué {$e->nombre} no llevará agente?" : "¿Por qué no se migra {$e->nombre}?" }}">
                                        @csrf
                                        <input type="hidden" name="accion" value="no_migrar">
                                        <input type="hidden" name="motivo" value="">
                                        <button class="btn btn-outline-secondary btn-sm" title="{{ $e->estado === 'cargado' ? 'Sacarlo del total: nunca llevará agente' : 'Sacarlo del total: no se va a migrar' }}">
                                            <i class="bi bi-slash-circle"></i> {{ $e->estado === 'cargado' ? 'Sin agente' : 'No se migra' }}
                                        </button>
                                    </form>
                                @endif
                                @if($e->decision === 'migrar' && $e->excluido_auto)
                                    <form method="POST" action="{{ route('inventario.migracion.decision', $e) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="accion" value="limpiar">
                                        <button class="btn btn-link btn-sm text-muted" title="Volver a tratarlo como etiquetado">Quitar marca</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-vacio icono="bi-check2-circle">Nada en esta lista.</x-vacio></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-3 py-2">{{ $filas->links() }}</div>
    </x-panel>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    // Papelera: confirmar y bloquear el botón mientras GLPI trabaja (cientos de equipos tardan).
    document.addEventListener('submit', function (ev) {
        const f = ev.target.closest('.mg-confirmar');
        if (!f) return;
        if (!confirm(f.dataset.pregunta)) { ev.preventDefault(); return; }
        const b = f.querySelector('button');
        b.disabled = true;
        b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Enviando…';
    });

    // «No se migra» pide el motivo antes de enviar.
    document.addEventListener('submit', function (ev) {
        const f = ev.target.closest('.mg-no-migrar');
        if (!f) return;
        const motivo = prompt(f.dataset.pregunta + '\n(ej.: sin conexión a la red, se da de baja, equipo de bodega, servidor que se apaga)');
        if (!motivo || !motivo.trim()) { ev.preventDefault(); return; }
        f.querySelector('[name=motivo]').value = motivo.trim().slice(0, 300);
    });

    const datos = @json($chart);
    const lienzo = document.getElementById('mg-grafico');
    if (!lienzo || !window.Chart) return;
    const oscuro = document.documentElement.dataset.bsTheme === 'dark';
    const tinta  = oscuro ? '#cbd5e1' : '#475569';
    new Chart(lienzo, {
        data: {
            labels: datos.etiquetas,
            datasets: [
                { type: 'line', label: 'Acumulado', data: datos.acumulado, borderColor: '#00695a', backgroundColor: '#00695a', yAxisID: 'y', tension: .25, pointRadius: 2 },
                { type: 'bar',  label: 'Migrados en la semana', data: datos.nuevos, backgroundColor: 'rgba(132,204,22,.55)', yAxisID: 'y1', borderRadius: 4 },
            ],
        },
        options: {
            maintainAspectRatio: false,
            plugins: { legend: { labels: { color: tinta, boxWidth: 10, font: { size: 11 } } } },
            scales: {
                x:  { ticks: { color: tinta, font: { size: 10 } }, grid: { display: false } },
                y:  { beginAtZero: true, suggestedMax: datos.total, ticks: { color: tinta, font: { size: 10 } } },
                y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { color: tinta, font: { size: 10 }, precision: 0 } },
            },
        },
    });
})();
</script>
@endpush
