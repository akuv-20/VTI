@extends('layouts.app')

@section('content')
@php
    // Filtros de drill-down que llegan del dashboard. Se preservan en el
    // buscador y los tiles, y cada uno muestra su chip para quitarlo.
    $drills = array_merge(
        array_filter([
            'version_agente' => $versionAgente ?? null,
            'so'             => $so ?? null,
            'ubicacion'      => $ubicacion ?? null,
            'forticlient'    => $forticlient ?? null,
        ]),
        $boolDrills ?? []
    );
    // Los booleanos muestran su etiqueta completa; los demás, prefijo + valor.
    $boolDrillKeys = ['sin_agente', 'agente_inactivo', 'duplicados'];
    // Semáforo de días sin conexión, para Logon AD y Logon GLPI:
    // verde 0–14, amarillo 15–29, rojo 30 o más.
    $semaforoDias = fn(int $d) => match (true) {
        $d >= 30 => 'background:#fee2e2;color:#b91c1c;border-color:#fca5a5',
        $d >= 15 => 'background:#fef3c7;color:#b45309;border-color:#fde68a',
        default  => 'background:#dcfce7;color:#15803d;border-color:#86efac',
    };
    $drillLabels = [
        'version_agente'  => ['Agente GLPI v',                          'bi-hdd-network'],
        'so'              => ['SO: ',                                   'bi-windows'],
        'ubicacion'       => ['Ubicación: ',                            'bi-geo-alt-fill'],
        'forticlient'     => ['',                                       'bi-shield-lock'],
        'sin_agente'      => ['Sin agente',                             'bi-plugin'],
        'agente_inactivo' => ['Agente inactivo +' . ($diasAgente ?? 90) . 'd', 'bi-wifi-off'],
        'duplicados'      => ['Duplicados por serial',                  'bi-copy'],
    ];
    // Texto del chip cuando el valor crudo no se lee bien («FortiClient VPN|7.4.3»).
    $drillTextos = [];
    if (!empty($forticlient)) {
        $drillTextos['forticlient'] = $forticlient === 'sin' ? 'Sin FortiClient' : str_replace('|', ' ', $forticlient);
    }
@endphp
<style>
    .iue-tiles { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:.6rem; margin-bottom:1rem; }
    .iue-tile {
        background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde, #e2e8f0); border-left-width:4px; border-radius:10px;
        padding:.7rem .9rem; text-decoration:none; display:block; color:inherit;
        transition:box-shadow .12s, transform .08s;
    }
    .iue-tile:hover  { box-shadow:0 3px 12px rgba(0,0,0,.08); color:inherit; }
    .iue-tile.active { box-shadow:0 0 0 2px rgba(0,105,90,.35); }
    .iue-tile-val    { font-size:1.5rem; font-weight:800; line-height:1; }
    .iue-tile-lbl    { font-size:.72rem; color:var(--vti-suave, #64748b); margin-top:.25rem; display:flex; align-items:center; gap:.3rem; }

    .iue-badge {
        display:inline-flex; align-items:center; gap:.25rem;
        font-size:.72rem; font-weight:600; padding:1px 7px; border-radius:20px;
        border:1px solid transparent; white-space:nowrap;
    }
    /* Círculo con la inicial del antivirus (B = Bitdefender, E = ESET) */
    .iue-dom { display:inline-flex; align-items:center; gap:.25rem; font-size:.7rem; font-weight:700; padding:1px 7px; border-radius:20px; white-space:nowrap; color:#fff; }
    .iue-dom.otro { background:var(--vti-superficie-2, #f1f5f9); color:var(--vti-suave, #64748b); border:1px solid var(--vti-borde, #cbd5e1); }
    .iue-migrar { display:inline-flex; align-items:center; gap:.2rem; font-size:.66rem; font-weight:700; padding:0 6px; border-radius:20px; margin-top:2px;
                  background:var(--vti-p-violeta, #ede9fe); color:var(--vti-p-violeta-tx, #6d28d9); border:1px solid var(--vti-p-violeta-bd, #ddd6fe); white-space:nowrap; }
    .av-letra {
        display:inline-flex; align-items:center; justify-content:center;
        width:15px; height:15px; border-radius:50%;
        background:#16a34a; color:#fff; font-size:.62rem; font-weight:700;
        line-height:1; flex-shrink:0;
    }
</style>

<div class="container-fluid vti-page">

    <div class="vti-page-header">
        <h4 class="d-flex align-items-center gap-2 flex-wrap">
            <span><i class="bi bi-display-fill me-2" style="color:{{ $dom?->color() ?? 'var(--vti-marca)' }}"></i>Equipos</span>
        </h4>
        <div class="d-flex gap-2 align-items-center">
            <form method="GET" action="{{ route('inventario.todos.equipos') }}" class="vti-search">
                @if($filtro !== 'todos')
                    <input type="hidden" name="filtro" value="{{ $filtro }}">
                @endif
                @foreach($drills as $k => $v)
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach
                <input type="text" name="q" value="{{ $search }}"
                       class="form-control" placeholder="Buscar equipo, serial, usuario o SO…" style="width:250px">
                <button class="btn btn-primary btn-sm">
                    <i class="bi bi-search"></i>
                </button>
                @if($search)
                    <a href="{{ route('inventario.todos.equipos', array_merge(array_filter(['filtro' => $filtro === 'todos' ? null : $filtro]), $drills)) }}"
                       class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </form>
            @if($dom?->antivirus())
                <a href="{{ route("inventario.{$dom->clave}.excepciones") }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-shield-slash me-1"></i>Excepciones
                </a>
            @endif
            <a href="{{ $dom ? route("inventario.{$dom->clave}.cruce") : route('inventario.elegir.cruce') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-diagram-3 me-1"></i>Cruce AD
            </a>
            <form method="POST" action="{{ route('inventario.todos.refrescar') }}" class="d-inline">
                @csrf
                <button class="btn btn-outline-secondary btn-sm" title="Volver a leer los GLPI (se guardan 5 minutos)">
                    <i class="bi bi-arrow-clockwise"></i>
                </button>
            </form>
        </div>
    </div>

    @include('inventario._filtro_dominio', ['ruta' => 'inventario.todos.equipos'])

    @foreach($erroresGlpi as $glpiLabel => $glpiError)
        {{-- Sin la clase .alert: el layout borra las .alert a los pocos segundos. --}}
        <div class="mb-2 px-3 py-2 rounded-3 small" style="background:var(--vti-p-rojo, #fee2e2);color:var(--vti-p-rojo-tx, #991b1b);border:1px solid var(--vti-p-rojo-bd, #fca5a5)">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            No se pudo leer <strong>{{ $glpiLabel }}</strong>: sus equipos no aparecen en el listado.
            <a href="{{ route('admin.configuracion.index') }}#pane-glpi" style="color:inherit">Revisar la configuración</a>
            <span class="opacity-75">({{ \Illuminate\Support\Str::limit($glpiError, 140) }})</span>
        </div>
    @endforeach

    {{-- Indicadores: muestran el conteo y al pulsarlos filtran la tabla --}}
    <div class="iue-tiles">
        @foreach($filtros as $clave => [$lbl, $ico, $color])
        <a href="{{ route('inventario.todos.equipos', array_merge(array_filter(['filtro' => $clave, 'q' => $search]), $drills)) }}"
           class="iue-tile {{ $filtro === $clave ? 'active' : '' }}"
           style="border-left-color:{{ $color }}">
            <div class="iue-tile-val" style="color:{{ $clave === 'todos' ? '#1e293b' : $color }}">
                {{ number_format($conteos[$clave] ?? 0) }}
            </div>
            <div class="iue-tile-lbl"><i class="bi {{ $ico }}"></i>{{ $lbl }}</div>
        </a>
        @endforeach
    </div>

    @if($search)
        <p class="text-muted mb-2" style="font-size:.8rem">
            <i class="bi bi-funnel me-1"></i>Los indicadores reflejan la búsqueda «{{ $search }}».
        </p>
    @endif

    @if(count($drills))
        <div class="mb-2 d-flex flex-wrap gap-2">
            @foreach($drills as $k => $v)
            @php [$prefijo, $icono] = $drillLabels[$k] ?? ['', 'bi-funnel']; @endphp
            <span class="badge rounded-pill d-inline-flex align-items-center gap-2"
                  style="background:var(--vti-p-verde, #dcfce7);color:var(--vti-p-verde-tx, #166534);font-size:.78rem;padding:.4rem .7rem">
                <i class="bi {{ $icono }}"></i>
                {{ $prefijo }}@if(!in_array($k, $boolDrillKeys, true)){{ $drillTextos[$k] ?? $v }}@endif
                <a href="{{ route('inventario.todos.equipos', array_merge(array_filter(['filtro' => $filtro === 'todos' ? null : $filtro, 'q' => $search ?: null]), collect($drills)->except($k)->all())) }}"
                   class="text-decoration-none" style="color:var(--vti-p-verde-tx, #166534)" title="Quitar filtro">
                    <i class="bi bi-x-circle-fill"></i>
                </a>
            </span>
            @endforeach
        </div>
    @endif

    @foreach($erroresAd as $adLabel => $adError)
        <div class="mb-2 px-3 py-2 rounded-3 small" style="background:var(--vti-p-ambar, #fef3c7);color:var(--vti-p-ambar-tx, #92400e);border:1px solid var(--vti-p-ambar-bd, #fde68a)">
            <i class="bi bi-exclamation-triangle me-1"></i>
            No se pudo consultar el AD de {{ $adLabel }}: la columna «Logon AD» queda vacía para sus equipos.
            <span class="text-muted">({{ \Illuminate\Support\Str::limit($adError, 160) }})</span>
        </div>
    @endforeach

    <div class="vti-table-wrapper">
        <table class="vti-table">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th title="Dominio que informa el agente de GLPI">Dominio</th>
                    <th>Usuario Asignado</th>
                    <th>Usuario Alternativo</th>
                    <th>Marca / Modelo</th>
                    <th>N° Serie</th>
                    <th>Sistema Operativo</th>
                    <th>Ubicación</th>
                    <th>{{ $dom?->antivirus() ?: "Antivirus" }}</th>
                    <th title="Versión de FortiClient instalada, según el software que reporta el agente de GLPI">FortiClient</th>
                    <th title="Último inicio de sesión del equipo en el dominio (lastLogonTimestamp, puede atrasarse hasta ~14 días)">Logon AD</th>
                    <th title="Último reporte del agente de GLPI">Logon GLPI</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($computadores as $eq)
                @php
                    $ultimo = $eq->last_contact ? \Carbon\Carbon::parse($eq->last_contact) : null;
                    $dias   = $ultimo ? (int) floor($ultimo->diffInDays(now())) : null;
                    $avOk   = $eq->av_version !== null;
                    $avOn   = $avOk && (int) $eq->av_activo === 1;
                    $avSw   = !empty($eq->av_software);             // nombre del producto en el software, o null
                    $prot   = $avOn || $avSw;                       // protegido por cualquiera de las dos vías
                    // Letra distintiva: B = Bitdefender, E = ESET.
                    $avLetra = function ($nombre) {
                        $n = strtoupper((string) $nombre);
                        if (str_contains($n, 'ESET'))        return 'E';
                        if (str_contains($n, 'BITDEFENDER'))  return 'B';
                        return '';
                    };
                    // Mismo criterio que el SQL del indicador, evaluado sobre la
                    // fila ya cargada para no consultar una vez por equipo.
                    // Ya viene resuelto del inventario (mismas reglas que el indicador).
                    $exc    = !$prot && $eq->exceptuado;
                    // Logon en el AD: null si el equipo no tiene cuenta en el dominio.
                    $ad       = ($logonAd ?? [])["{$eq->fuente}-{$eq->id}"] ?? null;
                    $domEq    = $eq->dominio ? \App\Services\DominioInventario::de($eq->dominio) : null;
                    $adCaido  = $domEq && isset($erroresAd[$domEq->label()]);
                    $adLogon  = $ad['ultimo_login'] ?? null;
                    $adDias   = $adLogon ? (int) floor($adLogon->diffInDays(now())) : null;
                    // FortiClient: la versión más alta de las instaladas.
                    $forti = collect(explode(';', (string) ($eq->forticlient ?? '')))->filter()
                        ->map(fn($p) => array_pad(explode('|', $p, 2), 2, ''))
                        ->sort(fn($a, $b) => version_compare($b[1], $a[1]))->values();
                    // Semáforo: verde la última del parque (por producto), amarillo
                    // una 7 o superior atrasada, rojo de la 6 hacia abajo.
                    $fortiColor = $forti->isNotEmpty()
                        ? \App\Services\InventarioGlpi::ESTADOS_FORTI[\App\Services\InventarioGlpi::estadoForti($forti[0][0], $forti[0][1], $fortiMaximas ?? [])][1]
                        : null;
                @endphp
                <tr>
                    <td class="fw-semibold">{{ $eq->nombre_equipo }}</td>
                    <td>
                        @if($domEq)
                            <span class="iue-dom" style="background:{{ $domEq->color() }}">{{ $eq->dominio_nombre }}</span>
                        @elseif($eq->dominio_nombre)
                            <span class="iue-dom otro">{{ $eq->dominio_nombre }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                        @if($eq->por_migrar)
                            <div><span class="iue-migrar" title="Todavía está solo en {{ $eq->fuente_label }}: falta migrarlo a Helpdesk"><i class="bi bi-box-arrow-right"></i>por migrar</span></div>
                        @endif
                    </td>
                    <td>{{ trim($eq->nombre_usuario ?? '') ?: '—' }}</td>
                    <td style="font-size:.82rem">{{ $eq->usuario_alternativo ?: '—' }}</td>
                    <td>
                        @if($eq->marca || $eq->modelo)
                            {{ $eq->marca }} {{ $eq->modelo }}
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="font-monospace" style="font-size:.78rem">{{ $eq->numero_serie ?: '—' }}</td>
                    <td style="font-size:.8rem">{{ $eq->sistema_operativo ?: '—' }}</td>
                    <td style="font-size:.8rem">{{ $eq->ubicacion ?: '—' }}</td>
                    <td>
                        @if($avOn)
                            @php $letra = $avLetra($eq->av_nombre); @endphp
                            <span class="iue-badge" style="background:var(--vti-p-verde, #dcfce7);color:#16a34a;border-color:var(--vti-p-verde-bd, #86efac)"
                                  title="{{ $eq->av_nombre }} {{ $eq->av_version }}">
                                @if($letra)<span class="av-letra">{{ $letra }}</span>@else<i class="bi bi-shield-check"></i>@endif{{ $eq->av_version }}
                            </span>
                        @elseif($avSw)
                            @php $letra = $avLetra($eq->av_software); @endphp
                            <span class="iue-badge" style="background:var(--vti-p-verde, #dcfce7);color:#16a34a;border-color:var(--vti-p-verde-bd, #86efac)"
                                  title="{{ $eq->av_software }} — detectado en el software instalado (el agente no lo reportó en la sección de antivirus)">
                                @if($letra)<span class="av-letra">{{ $letra }}</span>@else<i class="bi bi-shield-check"></i>@endif instalado
                            </span>
                        @elseif($avOk)
                            <span class="iue-badge" style="background:var(--vti-p-ambar, #fef3c7);color:var(--vti-p-ambar-tx, #b45309);border-color:var(--vti-p-ambar-bd, #fde68a)"
                                  title="Instalado pero desactivado">
                                <i class="bi bi-shield-slash"></i>inactivo
                            </span>
                        @elseif($exc)
                            <span class="iue-badge" style="background:var(--vti-superficie-2, #f1f5f9);color:var(--vti-suave, #64748b);border-color:var(--vti-borde, #cbd5e1)"
                                  title="Exceptuado del indicador por una regla">
                                <i class="bi bi-shield-slash"></i>exceptuado
                            </span>
                        @else
                            <span class="iue-badge" style="background:var(--vti-p-rojo, #fee2e2);color:#dc2626;border-color:var(--vti-p-rojo-bd, #fca5a5)">
                                <i class="bi bi-shield-exclamation"></i>sin {{ implode(' / ', $eq->antivirus_lista) }}
                            </span>
                        @endif
                    </td>
                    <td style="font-size:.8rem">
                        @if($forti->isNotEmpty())
                            <span class="iue-badge font-monospace" style="{{ $fortiColor }}"
                                  title="{{ $forti->map(fn($f) => $f[0] . ' ' . $f[1])->implode(' · ') }}@isset($fortiMaximas[$forti[0][0]]) — última en el parque: {{ $fortiMaximas[$forti[0][0]] }}@endisset">{{ $forti[0][1] }}</span>
                            @if($forti[0][0] === 'FortiClient VPN')<span class="text-muted" style="font-size:.7rem"> VPN</span>@endif
                            @if($forti->count() > 1)<span class="text-muted" style="font-size:.7rem" title="Tiene más de una versión instalada">+{{ $forti->count() - 1 }}</span>@endif
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td style="font-size:.8rem">
                        @if(!$domEq)
                            <span class="text-muted fst-italic" title="Su agente no informa un dominio con AD configurado">—</span>
                        @elseif($adCaido)
                            <span class="text-muted" title="No se pudo consultar el AD">—</span>
                        @elseif(!$ad)
                            <span class="text-muted fst-italic" title="No hay cuenta de equipo con este nombre en el AD">no está en AD</span>
                        @elseif($ad['deshabilitada'])
                            <span class="iue-badge" style="background:var(--vti-superficie-2, #f1f5f9);color:var(--vti-suave, #64748b);border-color:var(--vti-borde, #cbd5e1)"
                                  title="{{ $adLogon ? 'Último logon: ' . $adLogon->format('d/m/Y') : 'Nunca inició sesión' }}">
                                <i class="bi bi-slash-circle"></i>deshabilitado
                            </span>
                        @elseif($adLogon)
                            <div class="text-nowrap">{{ $adLogon->format('d/m/Y') }}</div>
                            <span class="iue-badge" style="{{ $semaforoDias($adDias) }}">{{ number_format($adDias) }} d</span>
                        @else
                            <span class="text-muted fst-italic">nunca</span>
                        @endif
                    </td>
                    <td style="font-size:.8rem">
                        @if($ultimo)
                            <div class="text-nowrap">{{ $ultimo->format('d/m/Y') }}</div>
                            <span class="iue-badge" style="{{ $semaforoDias($dias) }}">{{ number_format($dias) }} d</span>
                        @else
                            <span class="text-muted fst-italic">sin agente</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="vti-actions justify-content-end">
                            <a href="{{ route('inventario.todos.equipos.show', [$eq->fuente, $eq->id]) }}"
                               class="vti-btn-view" title="Ver ficha" data-vti-panel>
                                <i class="bi bi-eye-fill"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr class="vti-empty">
                    <td colspan="13">
                        <i class="bi bi-inbox" style="font-size:1.4rem"></i>
                        <div class="mt-1">No se encontraron equipos con este filtro.</div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between align-items-center px-1">
        <small class="text-muted">{{ number_format($computadores->total()) }} equipos encontrados</small>
        {{ $computadores->links() }}
    </div>

</div>
@endsection
