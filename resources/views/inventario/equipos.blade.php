@extends('layouts.app')

@section('content')
@php
    $ruta = 'inventario.todos.equipos';
    $url  = fn(array $p) => route($ruta, $p);

    // Semáforo de días sin conexión, para Logon AD y Logon GLPI:
    // verde 0–14, amarillo 15–29, rojo 30 o más.
    $semaforoDias = fn(int $d) => match (true) {
        $d >= 30 => 'rojo',
        $d >= 15 => 'ambar',
        default  => 'verde',
    };
    // Letra distintiva del antivirus: B = Bitdefender, E = ESET.
    $avLetra = fn($nombre) => match (true) {
        str_contains(strtoupper((string) $nombre), 'ESET')        => 'E',
        str_contains(strtoupper((string) $nombre), 'BITDEFENDER') => 'B',
        default                                                   => '',
    };

    // Columnas: clave de orden => [título, explicación].
    $columnas = [
        'nombre'      => ['Nombre', null],
        'dominio'     => ['Dominio', 'Dominio que informa el agente de GLPI'],
        'usuario'     => ['Usuario Asignado', null],
        'alternativo' => ['Usuario Alternativo', null],
        'modelo'      => ['Marca / Modelo', null],
        'serie'       => ['N° Serie', null],
        'so'          => ['Sistema Operativo', null],
        'ubicacion'   => ['Ubicación', null],
        'antivirus'   => [$dom?->antivirus() ?: 'Antivirus', null],
        'forti'       => ['FortiClient', 'Versión de FortiClient instalada, según el software que reporta el agente de GLPI'],
        'logon_ad'    => ['Logon AD', 'Último inicio de sesión del equipo en el dominio (lastLogonTimestamp, puede atrasarse hasta ~14 días)'],
        'logon_glpi'  => ['Logon GLPI', 'Último reporte del agente de GLPI'],
    ];
    $facetas  = $lista->facetas();
    $chips    = $lista->chips();
    $sinNada  = ['dominio' => $dominioSel !== '' ? $dominioSel : 'todos'];
    $total    = $computadores->total();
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

    /* Barra de filtros */
    .iue-filtros { background:var(--vti-superficie, #fff); border:1px solid var(--vti-borde, #e2e8f0); border-radius:12px; padding:.7rem .8rem; margin-bottom:.75rem; }
    .iue-busca { display:flex; gap:.4rem; max-width:520px; margin-bottom:.6rem; }
    .iue-fac { display:flex; flex-wrap:wrap; gap:.4rem; }
    .iue-fac-btn {
        display:inline-flex; align-items:center; gap:.35rem; font-size:.8rem; padding:.3rem .7rem; border-radius:8px;
        border:1px solid var(--vti-borde, #cbd5e1); background:var(--vti-superficie, #fff); color:var(--vti-texto, #334155);
    }
    .iue-fac-btn:hover, .iue-fac-btn.show { border-color:var(--vti-marca); color:var(--vti-marca); }
    .iue-fac-btn.on { border-color:var(--vti-marca); background:var(--vti-marca-suave); color:var(--vti-marca); font-weight:600; }
    .iue-fac-btn .n { background:#00695a; color:#fff; border-radius:20px; font-size:.68rem; font-weight:700; padding:0 6px; }
    .iue-menu { padding:.5rem; min-width:270px; max-width:min(380px, 92vw); font-size:.82rem; }
    .iue-menu-lista { max-height:290px; overflow-y:auto; }
    .iue-op { display:flex; align-items:center; gap:.5rem; padding:.28rem .4rem; border-radius:6px; cursor:pointer; margin:0; color:var(--vti-texto, #334155); }
    .iue-op:hover { background:var(--vti-superficie-2, #f1f5f9); }
    .iue-op input { flex:none; margin:0; }
    .iue-op .n { margin-left:auto; color:var(--vti-suave, #64748b); font-size:.74rem; font-variant-numeric:tabular-nums; }
    .iue-op.cero { opacity:.55; }
    .iue-menu-pie { display:flex; justify-content:space-between; gap:.5rem; border-top:1px solid var(--vti-borde, #e2e8f0); padding-top:.5rem; margin-top:.4rem; }

    .iue-chip { display:inline-flex; align-items:center; gap:.4rem; font-size:.78rem; font-weight:600; padding:.25rem .7rem; border-radius:20px;
                background:var(--vti-p-verde, #dcfce7); color:var(--vti-p-verde-tx, #166534); }
    .iue-chip a { color:inherit; }

    /* Encabezados que ordenan */
    .vti-table thead th.iue-th { padding:0; }
    .iue-ord { display:flex; align-items:center; gap:.3rem; padding:10px 14px; color:inherit; text-decoration:none; }
    html.vti-compacto .iue-ord { padding:6px 10px; }
    .iue-ord:hover { color:var(--vti-marca); }
    .iue-ord i { font-size:.7rem; opacity:.35; }
    .iue-ord:hover i { opacity:.8; }
    .iue-th[aria-sort] .iue-ord { color:var(--vti-marca); }
    .iue-th[aria-sort] .iue-ord i { opacity:1; }

    .iue-badge {
        display:inline-flex; align-items:center; gap:.25rem;
        font-size:.72rem; font-weight:600; padding:1px 7px; border-radius:20px;
        border:1px solid transparent; white-space:nowrap;
    }
    .iue-badge.verde { background:var(--vti-p-verde, #dcfce7); color:var(--vti-p-verde-tx, #15803d); border-color:var(--vti-p-verde-bd, #86efac); }
    .iue-badge.ambar { background:var(--vti-p-ambar, #fef3c7); color:var(--vti-p-ambar-tx, #b45309); border-color:var(--vti-p-ambar-bd, #fde68a); }
    .iue-badge.rojo  { background:var(--vti-p-rojo, #fee2e2);  color:var(--vti-p-rojo-tx, #b91c1c);  border-color:var(--vti-p-rojo-bd, #fca5a5); }
    .iue-badge.gris  { background:var(--vti-superficie-2, #f1f5f9); color:var(--vti-suave, #64748b); border-color:var(--vti-borde, #cbd5e1); }
    .iue-dom { display:inline-flex; align-items:center; gap:.25rem; font-size:.7rem; font-weight:700; padding:1px 7px; border-radius:20px; white-space:nowrap; color:#fff; }
    .iue-dom.otro { background:var(--vti-superficie-2, #f1f5f9); color:var(--vti-suave, #64748b); border:1px solid var(--vti-borde, #cbd5e1); }
    .iue-migrar { display:inline-flex; align-items:center; gap:.2rem; font-size:.66rem; font-weight:700; padding:0 6px; border-radius:20px; margin-top:2px;
                  background:var(--vti-p-violeta, #ede9fe); color:var(--vti-p-violeta-tx, #6d28d9); border:1px solid var(--vti-p-violeta-bd, #ddd6fe); white-space:nowrap; }
    /* Círculo con la inicial del antivirus (B = Bitdefender, E = ESET) */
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
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="{{ route('inventario.todos.equipos.exportar', $lista->parametros(['por' => null])) }}" class="btn btn-success btn-sm" download
               title="Descarga en Excel los {{ number_format($total) }} equipos de la tabla (todas las páginas), con estos filtros y este orden">
                <i class="bi bi-file-earmark-excel me-1"></i>Exportar {{ number_format($total) }}
            </a>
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

    @include('inventario._filtro_dominio', ['ruta' => $ruta, 'conservar' => $lista->parametros(['dominio' => null])])

    @foreach($erroresGlpi as $glpiLabel => $glpiError)
        {{-- Sin la clase .alert: el layout borra las .alert a los pocos segundos. --}}
        <div class="mb-2 px-3 py-2 rounded-3 small" style="background:var(--vti-p-rojo, #fee2e2);color:var(--vti-p-rojo-tx, #991b1b);border:1px solid var(--vti-p-rojo-bd, #fca5a5)">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            No se pudo leer <strong>{{ $glpiLabel }}</strong>: sus equipos no aparecen en el listado ni en el Excel.
            <a href="{{ route('admin.configuracion.index') }}#pane-glpi" style="color:inherit">Revisar la configuración</a>
            <span class="opacity-75">({{ \Illuminate\Support\Str::limit($glpiError, 140) }})</span>
        </div>
    @endforeach

    {{-- Indicadores: muestran el conteo y al pulsarlos filtran la tabla --}}
    <div class="iue-tiles">
        @foreach($filtros as $clave => [$lbl, $ico, $color])
        <a href="{{ $url($lista->parametros(['filtro' => $clave === 'todos' ? null : $clave])) }}"
           class="iue-tile {{ $lista->filtro === $clave ? 'active' : '' }}"
           style="border-left-color:{{ $color }}">
            <div class="iue-tile-val" style="color:{{ $clave === 'todos' ? 'var(--vti-tinta, #1e293b)' : $color }}">
                {{ number_format($conteos[$clave] ?? 0) }}
            </div>
            <div class="iue-tile-lbl"><i class="bi {{ $ico }}"></i>{{ $lbl }}</div>
        </a>
        @endforeach
    </div>

    <x-vistas :ruta="$ruta" />

    {{-- Filtros. Se marcan varias opciones y la tabla se actualiza al cerrar el menú (script al final). --}}
    <form method="GET" action="{{ route($ruta) }}" class="iue-filtros" id="iueForm" data-vti-vivo>
        @foreach($lista->ocultos() as $k => $v)
            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
        @endforeach
        <div class="iue-busca">
            <input type="search" name="q" value="{{ $lista->q }}" class="form-control form-control-sm" autocomplete="off"
                   placeholder="Buscar equipo, serial, usuario, modelo, ubicación…" aria-label="Buscar en los equipos">
            <button class="btn btn-primary btn-sm" aria-label="Buscar"><i class="bi bi-search"></i></button>
        </div>
        <div class="iue-fac">
            @foreach($facetas as $k => $f)
            <div class="dropdown" data-iue-faceta>
                <button type="button" class="iue-fac-btn {{ $f['elegidos'] ? 'on' : '' }}" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <i class="bi {{ $f['icono'] }}"></i>{{ $f['etiqueta'] }}
                    @if($f['elegidos'])<span class="n">{{ $f['elegidos'] }}</span>@endif
                    <i class="bi bi-chevron-down" style="font-size:.6rem"></i>
                </button>
                <div class="dropdown-menu iue-menu">
                    @if(count($f['opciones']) > 9)
                        {{-- form="" la saca del formulario: filtra las opciones, no la tabla. --}}
                        <input type="search" form="" class="form-control form-control-sm mb-2" placeholder="Buscar en la lista…" data-iue-buscar aria-label="Buscar opción de {{ $f['etiqueta'] }}">
                    @endif
                    <div class="iue-menu-lista">
                        @forelse($f['opciones'] as $o)
                        <label class="iue-op {{ $o['n'] === 0 ? 'cero' : '' }}">
                            <input type="checkbox" class="form-check-input" name="{{ $k }}[]" value="{{ $o['valor'] }}" @checked($o['on'])>
                            <span>{{ $o['texto'] }}</span><span class="n">{{ number_format($o['n']) }}</span>
                        </label>
                        @empty
                        <div class="text-muted px-2 py-1">Sin opciones con los filtros actuales.</div>
                        @endforelse
                    </div>
                    <div class="iue-menu-pie">
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-iue-limpiar>Desmarcar</button>
                        <button type="button" class="btn btn-primary btn-sm" data-iue-aplicar>Aplicar</button>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </form>

    @if($lista->hayFiltros())
        <div class="mb-2 d-flex flex-wrap gap-2 align-items-center">
            @foreach($chips as $c)
            <span class="iue-chip">
                <i class="bi {{ $c['icono'] }}"></i>{{ $c['texto'] }}
                <a href="{{ $url($c['sin']) }}" title="Quitar este filtro" aria-label="Quitar el filtro {{ $c['texto'] }}"><i class="bi bi-x-circle-fill"></i></a>
            </span>
            @endforeach
            <a href="{{ $url($sinNada) }}" class="btn btn-link btn-sm p-0 text-decoration-none"><i class="bi bi-eraser me-1"></i>Limpiar todo</a>
        </div>
    @endif

    @foreach($erroresAd as $adClave => $adError)
        <div class="mb-2 px-3 py-2 rounded-3 small" style="background:var(--vti-p-ambar, #fef3c7);color:var(--vti-p-ambar-tx, #92400e);border:1px solid var(--vti-p-ambar-bd, #fde68a)">
            <i class="bi bi-exclamation-triangle me-1"></i>
            No se pudo consultar el AD de {{ \App\Services\DominioInventario::de($adClave)?->label() }}: la columna «Logon AD» queda vacía para sus equipos.
            <span class="text-muted">({{ \Illuminate\Support\Str::limit($adError, 160) }})</span>
        </div>
    @endforeach

    <div class="vti-table-wrapper">
        <table class="vti-table">
            <thead>
                <tr>
                    @foreach($columnas as $k => [$titulo, $ayuda])
                    @php $activa = $lista->orden === $k; @endphp
                    <th class="iue-th" @if($activa) aria-sort="{{ $lista->dir === 'desc' ? 'descending' : 'ascending' }}" @endif>
                        <a class="iue-ord" href="{{ $url($lista->parametrosOrden($k)) }}" title="{{ $ayuda ? $ayuda . '. ' : '' }}Ordenar por {{ $titulo }}">
                            {{ $titulo }}<i class="bi {{ $activa ? ($lista->dir === 'desc' ? 'bi-arrow-down' : 'bi-arrow-up') : 'bi-arrow-down-up' }}"></i>
                        </a>
                    </th>
                    @endforeach
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($computadores as $eq)
                @php $domEq = $eq->dominio ? \App\Services\DominioInventario::de($eq->dominio) : null; @endphp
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
                        @switch($eq->estado_av)
                            @case('protegido')
                                @php
                                    // Reportado por el agente como antivirus o, si no, visto entre el software instalado.
                                    $porAgente = (int) $eq->av_activo === 1;
                                    $letra = $avLetra($porAgente ? $eq->av_nombre : $eq->av_software);
                                @endphp
                                <span class="iue-badge verde"
                                      title="{{ $porAgente ? "{$eq->av_nombre} {$eq->av_version}" : "{$eq->av_software} — detectado en el software instalado (el agente no lo reportó en la sección de antivirus)" }}">
                                    @if($letra)<span class="av-letra">{{ $letra }}</span>@else<i class="bi bi-shield-check"></i>@endif {{ $porAgente ? $eq->av_version : 'instalado' }}
                                </span>
                                @break
                            @case('inactivo')
                                <span class="iue-badge ambar" title="Instalado pero desactivado"><i class="bi bi-shield-slash"></i>inactivo</span>
                                @break
                            @case('exceptuado')
                                <span class="iue-badge gris" title="Exceptuado del indicador por una regla"><i class="bi bi-shield-slash"></i>exceptuado</span>
                                @break
                            @case('sin_datos')
                                <span class="iue-badge gris" title="La ficha todavía no tiene agente: no se sabe si tiene antivirus"><i class="bi bi-question-circle"></i>sin datos</span>
                                @break
                            @default
                                <span class="iue-badge rojo"><i class="bi bi-shield-exclamation"></i>sin {{ implode(' / ', $eq->antivirus_lista) }}</span>
                        @endswitch
                    </td>
                    <td style="font-size:.8rem">
                        @if($eq->forti)
                            @php [$fProd, $fVer] = $eq->forti[0]; @endphp
                            {{-- Verde la última del parque (por producto), amarillo una 7 o superior atrasada, rojo de la 6 hacia abajo. --}}
                            <span class="iue-badge font-monospace {{ ['ultima' => 'verde', 'desactualizada' => 'ambar'][$eq->estado_forti] ?? 'rojo' }}"
                                  title="{{ collect($eq->forti)->map(fn($f) => $f[0] . ' ' . $f[1])->implode(' · ') }}@isset($fortiMaximas[$fProd]) — última en el parque: {{ $fortiMaximas[$fProd] }}@endisset">{{ $fVer }}</span>
                            @if($fProd === 'FortiClient VPN')<span class="text-muted" style="font-size:.7rem"> VPN</span>@endif
                            @if(count($eq->forti) > 1)<span class="text-muted" style="font-size:.7rem" title="Tiene más de una versión instalada">+{{ count($eq->forti) - 1 }}</span>@endif
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td style="font-size:.8rem">
                        @switch($eq->estado_ad)
                            @case('sin_dominio')
                                <span class="text-muted fst-italic" title="Su agente no informa un dominio con AD configurado">—</span>
                                @break
                            @case('sin_respuesta')
                                <span class="text-muted" title="No se pudo consultar el AD">—</span>
                                @break
                            @case('no_esta')
                                <span class="text-muted fst-italic" title="No hay cuenta de equipo con este nombre en el AD">no está en AD</span>
                                @break
                            @case('deshabilitado')
                                <span class="iue-badge gris" title="{{ $eq->ultimo_ad ? 'Último logon: ' . $eq->ultimo_ad->format('d/m/Y') : 'Nunca inició sesión' }}">
                                    <i class="bi bi-slash-circle"></i>deshabilitado
                                </span>
                                @break
                            @case('nunca')
                                <span class="text-muted fst-italic">nunca</span>
                                @break
                            @default
                                <div class="text-nowrap">{{ $eq->ultimo_ad->format('d/m/Y') }}</div>
                                <span class="iue-badge {{ $semaforoDias($eq->dias_ad) }}">{{ number_format($eq->dias_ad) }} d</span>
                        @endswitch
                    </td>
                    <td style="font-size:.8rem">
                        @if($eq->ultimo_glpi)
                            <div class="text-nowrap">{{ $eq->ultimo_glpi->format('d/m/Y') }}</div>
                            <span class="iue-badge {{ $semaforoDias($eq->dias_glpi) }}">{{ number_format($eq->dias_glpi) }} d</span>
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
                        <div class="mt-1">No se encontraron equipos con estos filtros.</div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between align-items-center px-1 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <label class="small text-muted" for="iuePor">Por página</label>
            <select id="iuePor" name="por" form="iueForm" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                @foreach(\App\Services\ListadoEquipos::POR_PAGINA as $n)
                    <option value="{{ $n }}" @selected($lista->por === $n)>{{ $n }}</option>
                @endforeach
            </select>
            @unless($computadores->hasPages())<small class="text-muted">{{ number_format($total) }} {{ $total === 1 ? 'equipo' : 'equipos' }}</small>@endunless
        </div>
        {{ $computadores->links() }}
    </div>

</div>
@endsection

@push('scripts')
<script>
/* Filtros por columna. Delegado en el documento: la tabla viva reemplaza la
   página entera en cada filtro y se llevaría cualquier otro oyente. */
(() => {
    const deFaceta = el => el.closest?.('[data-iue-faceta]');
    const marcadas = f => [...f.querySelectorAll('input[type=checkbox]:checked')].map(i => i.value).join('\n');
    const sinTildes = t => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    document.addEventListener('shown.bs.dropdown', e => {
        const f = deFaceta(e.target);
        if (!f) return;
        f.dataset.antes = marcadas(f);
        f.querySelector('[data-iue-buscar]')?.focus();
    });
    // Se filtra al cerrar el menú, para poder marcar varias opciones de una vez.
    document.addEventListener('hidden.bs.dropdown', e => {
        const f = deFaceta(e.target);
        if (f && f.isConnected && f.dataset.antes !== marcadas(f)) f.closest('form').requestSubmit();
    });
    document.addEventListener('input', e => {
        if (!e.target.matches?.('[data-iue-buscar]')) return;
        const q = sinTildes(e.target.value.trim());
        deFaceta(e.target).querySelectorAll('.iue-op').forEach(o => { o.hidden = !sinTildes(o.children[1].textContent).includes(q); o.style.display = o.hidden ? 'none' : ''; });
    });
    document.addEventListener('keydown', e => {
        if (e.key !== 'Enter' || !deFaceta(e.target)?.querySelector('.iue-menu.show')) return;
        if (e.target.matches('button')) return;
        e.preventDefault();
        cerrar(deFaceta(e.target));
    });
    document.addEventListener('click', e => {
        const f = deFaceta(e.target);
        if (!f) return;
        if (e.target.closest('[data-iue-aplicar]')) cerrar(f);
        if (e.target.closest('[data-iue-limpiar]')) f.querySelectorAll('input[type=checkbox]').forEach(i => { i.checked = false; });
    });
    const cerrar = f => bootstrap.Dropdown.getOrCreateInstance(f.querySelector('[data-bs-toggle="dropdown"]')).hide();
})();
</script>
@endpush
