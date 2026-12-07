{{--
    Un bloque de resumen del inicio, pedido por AJAX (HomeController@resumen).
    Devuelve el header y el cuerpo del panel; el contenedor lo pone home.blade.php.
    Los gráficos son SVG en línea: llegan dibujados y no necesitan JS.
--}}
@php
    $fmt = fn($n) => number_format((int) $n, 0, ',', '.');
    $titulos = [
        'servidores' => ['CheckMK en vivo',     'bi-hdd-network-fill', '#0ea5e9'],
        'asistencia' => ['Mesa de ayuda hoy',   'bi-headset',          '#e11d48'],
        'inventario' => ['Inventario TI',       'bi-pc-display',       '#0891b2'],
        'licencias'  => ['Licencias',           'bi-key-fill',         '#ca8a04'],
        'ad'         => ['Active Directory',    'bi-diagram-3-fill',   'var(--vti-marca)'],
        'entra'      => ['Entra ID · MFA',      'bi-shield-lock-fill', '#7c3aed'],
    ];
    [$titulo, $icono, $color] = $titulos[$bloque];
    $ok = $d['ok'] ?? false;
@endphp

<header>
    <h6><i class="bi {{ $icono }}" style="color:{{ $color }}"></i>{{ $titulo }}</h6>
    @if(!empty($d['url']))
    <a href="{{ $d['url'] }}" class="go">abrir <i class="bi bi-arrow-right"></i></a>
    @endif
</header>

<div class="bd">
@if(!$ok)
    <div class="vacio">
        <i class="bi bi-plug d-block mb-2" style="font-size:1.6rem"></i>
        No se pudo leer la información
        @if(!empty($d['error']))<div class="rs-err" title="{{ $d['error'] }}">{{ \Illuminate\Support\Str::limit($d['error'], 90) }}</div>@endif
    </div>

{{-- ── Servidores ──────────────────────────────────────────────────────── --}}
@elseif($bloque === 'servidores')
    @php
        $e = $d['estados'];
        $segs = [['up', '#16a34a', 'Arriba'], ['down', '#dc2626', 'Caídos'], ['unreach', '#f97316', 'Inalcanzables'], ['mant', '#94a3b8', 'Mantención']];
    @endphp
    <div class="rs-top">
        <div class="rs-big" style="color:{{ $d['pct'] >= 99 ? '#16a34a' : ($d['pct'] >= 95 ? '#d97706' : '#dc2626') }}">{{ $d['pct'] }}<small>%</small></div>
        <div class="rs-sub">{{ $e['up'] }} de {{ $d['total'] - $e['mant'] }} hosts arriba
            @if($e['mant'])<br><span class="text-muted">{{ $e['mant'] }} en mantención</span>@endif
        </div>
    </div>
    <div class="rs-barra" title="Hosts por estado">
        @foreach($segs as [$k, $c, $l])
            @if($e[$k])<span style="flex:{{ $e[$k] }};background:{{ $c }}" title="{{ $l }}: {{ $e[$k] }}"></span>@endif
        @endforeach
    </div>
    <div class="kpis mt-2">
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $e['down'] + $e['unreach'] ? '#dc2626' : '#16a34a' }}">
            <div class="n" @if($e['down'] + $e['unreach']) style="color:#dc2626" @endif>{{ $e['down'] + $e['unreach'] }}</div><div class="l">Hosts caídos</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $d['serv_crit'] ? '#dc2626' : '#16a34a' }}">
            <div class="n">{{ $d['serv_crit'] }}</div><div class="l">Servicios crít.</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $d['serv_warn'] ? '#f59e0b' : '#16a34a' }}">
            <div class="n">{{ $d['serv_warn'] }}</div><div class="l">Advertencias</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $d['n_discos'] ? '#dc2626' : '#16a34a' }}">
            <div class="n" @if($d['n_discos']) style="color:#dc2626" @endif>{{ $d['n_discos'] }}</div><div class="l">Discos crít.</div>
        </a>
    </div>

    @if(count($d['caidos']) || count($d['discos']) || count($d['problemas']))
    <div class="rs-lista mt-2">
        @foreach($d['caidos'] as $h)
        <a href="{{ $d['url'] }}"><i class="bi bi-x-octagon-fill" style="color:#dc2626"></i>
            <span class="nm">{{ $h['host'] }}</span>
            <span class="vl rs-rojo">caído {{ $h['desde'] ? \Carbon\Carbon::createFromTimestamp($h['desde'])->locale('es')->diffForHumans(null, true) : '' }}</span></a>
        @endforeach
        @foreach($d['discos'] as $x)
        <a href="{{ $d['url'] }}"><i class="bi bi-device-hdd-fill" style="color:#dc2626"></i>
            <span class="nm">{{ $x['host'] }} · {{ $x['disco'] }}</span>
            <span class="vl rs-rojo">{{ $x['pct'] }}%@if($x['libre'] !== null) · {{ $x['libre'] }} GiB libres @endif</span></a>
        @endforeach
        @foreach(array_slice($d['problemas'], 0, max(0, 5 - count($d['caidos']) - count($d['discos']))) as $h)
        <a href="{{ $d['url'] }}"><i class="bi bi-exclamation-triangle-fill" style="color:{{ $h['cr'] ? '#dc2626' : '#f59e0b' }}"></i>
            <span class="nm">{{ $h['host'] }}</span>
            <span class="vl">@if($h['cr'])<b class="rs-rojo">{{ $h['cr'] }} crít.</b>@endif @if($h['wa'])<span class="rs-ambar">{{ $h['wa'] }} adv.</span>@endif</span></a>
        @endforeach
    </div>
    @else
    <div class="rs-ok mt-2"><i class="bi bi-check-circle-fill"></i> Sin servicios en problema</div>
    @endif

{{-- ── Mesa de ayuda ───────────────────────────────────────────────────── --}}
@elseif($bloque === 'asistencia')
    @php
        $hora = (int) now(\App\Services\RankingTickets::ZONA)->format('G');
        $desde = 7;
        $hasta = max($hora, 19);
        $rango = range($desde, $hasta);
        $max = max(1, max(array_map(fn($i) => max($d['creados_hora'][$i], $d['soluc_hora'][$i]), $rango)));
        $ancho = 100 / count($rango);
        $flecha = function ($hoy, $ayer) {
            if ($hoy == $ayer) return '';
            return $hoy > $ayer ? '<i class="bi bi-arrow-up-short"></i>' : '<i class="bi bi-arrow-down-short"></i>';
        };
        $balance = $d['solucionados'] - $d['creados'];
    @endphp
    <div class="rs-dos">
        <div>
            <div class="rs-mini-l">Creados</div>
            <div class="rs-mini-n" style="color:#e11d48">{{ $d['creados'] }}</div>
            <div class="rs-mini-c" title="Ayer a esta hora">{!! $flecha($d['creados'], $d['creados_ayer']) !!} ayer {{ $d['creados_ayer'] }}</div>
        </div>
        <div>
            <div class="rs-mini-l">Solucionados</div>
            <div class="rs-mini-n" style="color:#16a34a">{{ $d['solucionados'] }}</div>
            <div class="rs-mini-c" title="Ayer a esta hora">{!! $flecha($d['solucionados'], $d['soluc_ayer']) !!} ayer {{ $d['soluc_ayer'] }}</div>
        </div>
        <div>
            <div class="rs-mini-l">Balance</div>
            <div class="rs-mini-n" style="color:{{ $balance >= 0 ? '#16a34a' : '#d97706' }}">{{ $balance > 0 ? '+' : '' }}{{ $balance }}</div>
            <div class="rs-mini-c">{{ $balance >= 0 ? 'la cola baja' : 'la cola sube' }}</div>
        </div>
        <div>
            <div class="rs-mini-l">En cola</div>
            <div class="rs-mini-n">{{ $d['cola'] }}</div>
            <div class="rs-mini-c">CL {{ $d['por_pais']['chile'] ?? 0 }} · PE {{ $d['por_pais']['peru'] ?? 0 }}</div>
        </div>
    </div>

    <svg class="rs-horas" viewBox="0 0 100 34" preserveAspectRatio="none" role="img" aria-label="Tickets por hora hoy">
        @foreach($rango as $n => $i)
            @php $hc = $d['creados_hora'][$i] / $max * 28; $hs = $d['soluc_hora'][$i] / $max * 28; @endphp
            <rect x="{{ $n * $ancho + $ancho * .12 }}" y="{{ 30 - $hc }}" width="{{ $ancho * .36 }}" height="{{ $hc }}" fill="#e11d48" opacity="{{ $i > $hora ? .25 : .85 }}"><title>{{ $i }}:00 · {{ $d['creados_hora'][$i] }} creados</title></rect>
            <rect x="{{ $n * $ancho + $ancho * .52 }}" y="{{ 30 - $hs }}" width="{{ $ancho * .36 }}" height="{{ $hs }}" fill="#16a34a" opacity="{{ $i > $hora ? .25 : .85 }}"><title>{{ $i }}:00 · {{ $d['soluc_hora'][$i] }} solucionados</title></rect>
        @endforeach
        <line x1="0" x2="100" y1="30.2" y2="30.2" stroke="#e2e8f0" stroke-width=".4"/>
    </svg>
    <div class="rs-horas-eje"><span>{{ $desde }}:00</span><span>ahora {{ $hora }}:00</span><span>{{ $hasta }}:00</span></div>

    <div class="kpis mt-2">
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $d['sin_tecnico'] ? '#dc2626' : '#16a34a' }}" title="{{ $d['mas_antiguo'] ? 'El más antiguo espera hace ' . $d['mas_antiguo'] : '' }}">
            <div class="n" @if($d['sin_tecnico']) style="color:#dc2626" @endif>{{ $d['sin_tecnico'] }}</div><div class="l">Sin técnico</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:#0ea5e9">
            <div class="n">{{ $d['nuevos'] }}</div><div class="l">Nuevos</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:#f59e0b">
            <div class="n">{{ $d['espera'] }}</div><div class="l">En espera</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $d['estancados'] ? '#d97706' : '#16a34a' }}">
            <div class="n">{{ $d['estancados'] }}</div><div class="l">Estancados +7 d</div>
        </a>
    </div>
    <div class="rs-pie">
        <a href="{{ $d['url'] }}"><i class="bi bi-display"></i> Monitor en vivo</a>
        <a href="{{ $d['url_ranking'] }}"><i class="bi bi-trophy"></i> Ranking de técnicos</a>
    </div>

{{-- ── Inventario ──────────────────────────────────────────────────────── --}}
@elseif($bloque === 'inventario')
    <div class="rs-doms">
    @foreach($d['dominios'] as $dom)
        <div class="rs-dom" style="--c:{{ $dom['color'] }}">
            <a href="{{ $dom['url'] }}" class="rs-dom-h"><i class="bi {{ $dom['icono'] }}"></i> {{ $dom['label'] }}
                @if($dom['ok'])<span>{{ $fmt($dom['total']) }} equipos</span>@endif</a>
            @if(!$dom['ok'])
                <div class="vacio py-2">GLPI sin conexión</div>
            @else
                @php
                    $pctAv = $dom['total'] && $dom['sin_antivirus'] !== null ? round(($dom['total'] - $dom['sin_antivirus']) / $dom['total'] * 100) : null;
                @endphp
                @if($pctAv !== null)
                <a href="{{ $dom['url_sin_antivirus'] }}" class="rs-medidor">
                    <span class="rs-medidor-l">Con {{ $dom['antivirus'] }}</span>
                    <span class="rs-medidor-b"><span style="width:{{ $pctAv }}%;background:{{ $pctAv >= 95 ? '#16a34a' : ($pctAv >= 85 ? '#d97706' : '#dc2626') }}"></span></span>
                    <span class="rs-medidor-v">{{ $pctAv }}%</span>
                </a>
                @endif
                <div class="rs-filas">
                    @if($dom['sin_antivirus'] !== null)
                    <a href="{{ $dom['url_sin_antivirus'] }}"><span>Sin {{ $dom['antivirus'] }}</span><b @class(['rs-rojo' => $dom['sin_antivirus']])>{{ $fmt($dom['sin_antivirus']) }}</b></a>
                    @endif
                    <a href="{{ $dom['url_sin_usuario'] }}"><span>Sin usuario asignado</span><b @class(['rs-ambar' => $dom['sin_usuario']])>{{ $fmt($dom['sin_usuario']) }}</b></a>
                    <a href="{{ $dom['url_sin_ubicacion'] }}"><span>Sin ubicación</span><b @class(['rs-ambar' => $dom['sin_ubicacion']])>{{ $fmt($dom['sin_ubicacion']) }}</b></a>
                    <a href="{{ $dom['url'] }}"><span>Agente sin reportar +30 d</span><b @class(['rs-ambar' => $dom['agente_viejo']])>{{ $fmt($dom['agente_viejo']) }}</b></a>
                    <a href="{{ $dom['url_equipos'] }}"><span>Con FortiClient</span><b>{{ $fmt($dom['forti']) }}</b></a>
                </div>
                @if(count($dom['por_so']))
                <div class="rs-so">
                    @foreach($dom['por_so'] as $so => $n)
                    <span title="{{ $so }}: {{ $n }}">{{ \Illuminate\Support\Str::limit(str_replace(['Microsoft ', ' Professional', ' Pro'], ['', ' Pro', ' Pro'], $so), 22) }} <b>{{ $fmt($n) }}</b></span>
                    @endforeach
                </div>
                @endif
            @endif
        </div>
    @endforeach
    </div>

{{-- ── Licencias ───────────────────────────────────────────────────────── --}}
@elseif($bloque === 'licencias')
    @php
        $seg = [['vencida', '#dc2626', 'Vencidas'], ['por_vencer', '#f59e0b', 'Por vencer'], ['vigente', '#16a34a', 'Vigentes'], ['perpetua', '#94a3b8', 'Sin vencimiento']];
    @endphp
    <div class="rs-top">
        <div class="rs-big">{{ $d['total'] }}</div>
        <div class="rs-sub">licencias registradas<br><span class="text-muted">GLPI Unifrutti</span></div>
    </div>
    @if($d['total'])
    <div class="rs-barra">
        @foreach($seg as [$k, $c, $l])
            @if($d[$k])<span style="flex:{{ $d[$k] }};background:{{ $c }}" title="{{ $l }}: {{ $d[$k] }}"></span>@endif
        @endforeach
    </div>
    <div class="rs-leyenda">
        @foreach($seg as [$k, $c, $l])<span><i style="background:{{ $c }}"></i>{{ $l }} <b>{{ $d[$k] }}</b></span>@endforeach
    </div>
    @endif
    @if(count($d['proximas']))
    <div class="rs-lista mt-2">
        @foreach($d['proximas'] as $l)
        <a href="{{ route('licencias.show', $l['id']) }}">
            <i class="bi {{ $l['estado'] === 'vencida' ? 'bi-x-circle-fill' : 'bi-clock-fill' }}" style="color:{{ $l['estado'] === 'vencida' ? '#dc2626' : '#f59e0b' }}"></i>
            <span class="nm">{{ $l['nombre'] }}</span>
            <span class="vl {{ $l['estado'] === 'vencida' ? 'rs-rojo' : 'rs-ambar' }}">
                {{ $l['dias'] < 0 ? 'venció hace ' . abs($l['dias']) . ' d' : ($l['dias'] === 0 ? 'vence hoy' : 'en ' . $l['dias'] . ' d') }}
            </span>
        </a>
        @endforeach
    </div>
    @elseif($d['total'])
    <div class="rs-ok mt-2"><i class="bi bi-check-circle-fill"></i> Ninguna vence en los próximos {{ \App\Services\LicenciasGlpi::AVISO_DIAS }} días</div>
    @endif

{{-- ── Active Directory ────────────────────────────────────────────────── --}}
@elseif($bloque === 'ad')
    <div class="rs-tabla-wrap">
    <table class="rs-tabla">
        <thead><tr>
            <th>Dominio</th>
            <th title="Cuentas de persona no deshabilitadas">Personas</th>
            <th title="Personas habilitadas sin iniciar sesión hace más de 90 días">Inactivas 90 d</th>
            <th>Bloqueadas</th>
            <th title="Cuentas en grupos privilegiados">Admins</th>
            <th title="Equipos habilitados">Equipos</th>
            <th title="Equipos habilitados sin conectarse hace más de 90 días">Equipos inact.</th>
        </tr></thead>
        <tbody>
        @foreach($d['dominios'] as $x)
            <tr>
                <td>
                    @if($x['url'])<a href="{{ $x['url'] }}">@endif
                    <b>{{ $x['dominio'] ?? $x['grupo'] }}</b>
                    @if($x['url'])</a>@endif
                    <div class="rs-dim">{{ $x['grupo'] }}@if($x['pais']) · {{ $x['pais'] }}@endif</div>
                </td>
                @if(!$x['ok'])
                    <td colspan="6" class="rs-dim">Sin conexión con el controlador de dominio</td>
                @else
                    <td><b>{{ $fmt($x['personas']) }}</b></td>
                    <td @class(['rs-ambar' => $x['inactivas']])>{{ $fmt($x['inactivas']) }}</td>
                    <td @class(['rs-rojo' => $x['bloqueadas']])>{{ $fmt($x['bloqueadas']) }}</td>
                    <td>{{ $fmt($x['admins']) }}</td>
                    <td>{{ $fmt($x['equipos']) }}</td>
                    <td @class(['rs-ambar' => $x['equipos_inact']])>{{ $fmt($x['equipos_inact']) }}</td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div class="rs-pie">
        @php $gen = collect($d['dominios'])->pluck('generado')->filter()->first(); @endphp
        @if($gen)<span class="rs-dim"><i class="bi bi-clock-history"></i> leído {{ $gen }}</span>@endif
        @if($d['url_consolidado'])<a href="{{ $d['url_consolidado'] }}"><i class="bi bi-collection"></i> Consolidado AD</a>@endif
    </div>

{{-- ── Entra ID ────────────────────────────────────────────────────────── --}}
@elseif($bloque === 'entra')
    @php
        $r = 26; $circ = 2 * M_PI * $r; $pct = (float) $d['pct'];
        $cMfa = $pct >= 90 ? '#16a34a' : ($pct >= 60 ? '#d97706' : '#dc2626');
    @endphp
    <div class="d-flex align-items-center gap-3">
        <svg width="84" height="84" viewBox="0 0 64 64" class="flex-shrink-0" role="img" aria-label="{{ $pct }}% con MFA">
            <circle cx="32" cy="32" r="{{ $r }}" fill="none" stroke="#f1f5f9" stroke-width="7"/>
            <circle cx="32" cy="32" r="{{ $r }}" fill="none" stroke="{{ $cMfa }}" stroke-width="7" stroke-linecap="round"
                    stroke-dasharray="{{ $circ * $pct / 100 }} {{ $circ }}" transform="rotate(-90 32 32)" class="rs-anillo"/>
            <text x="32" y="35" text-anchor="middle" font-size="12" font-weight="700" fill="#1e293b">{{ round($pct) }}%</text>
        </svg>
        <div style="min-width:0">
            <div style="font-size:.95rem;font-weight:700;color:var(--vti-tinta, #1e293b)">{{ $fmt($d['con_mfa']) }} <span style="font-weight:400;color:var(--vti-suave, #64748b);font-size:.78rem">de {{ $fmt($d['con_mfa'] + $d['sin_mfa']) }} cuentas con MFA</span></div>
            <div class="rs-dim">{{ $fmt($d['total']) }} cuentas internas habilitadas
                @if($d['sin_dato']) · {{ $d['sin_dato'] }} sin dato @endif</div>
            @if(count($d['metodos']))
            <div class="rs-so mt-1">
                @foreach($d['metodos'] as $m => $n)<span>{{ \App\Services\RegistroMfa::METODOS[$m] ?? $m }} <b>{{ $fmt($n) }}</b></span>@endforeach
            </div>
            @endif
        </div>
    </div>
    <div class="kpis mt-2">
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $d['admins_sin'] ? '#dc2626' : '#16a34a' }}">
            <div class="n" @if($d['admins_sin']) style="color:#dc2626" @endif>{{ $d['admins_sin'] }}<small style="font-size:.7rem;color:var(--vti-suave, #94a3b8)">/{{ $d['admins'] }}</small></div><div class="l">Admins sin MFA</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:{{ $d['lic_sin'] ? '#f59e0b' : '#16a34a' }}">
            <div class="n">{{ $fmt($d['lic_sin']) }}</div><div class="l">Licenciados sin MFA</div>
        </a>
        <a href="{{ $d['url'] }}" style="border-left-color:#94a3b8">
            <div class="n">{{ $fmt($d['sin_mfa']) }}</div><div class="l">Cuentas sin MFA</div>
        </a>
    </div>
    <div class="rs-pie">
        <span class="rs-dim"><i class="bi bi-clock-history"></i> reporte {{ $d['generado'] }}</span>
        <a href="{{ $d['url_entra'] }}"><i class="bi bi-microsoft"></i> Auditoría Entra</a>
        <a href="{{ $d['url_buzones'] }}"><i class="bi bi-envelope"></i> Buzones</a>
    </div>
@endif
</div>
