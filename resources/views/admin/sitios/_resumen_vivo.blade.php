{{-- Bloque diferido de la ficha 360° del sitio: estado de sus hosts y su última semana en CheckMK. --}}
@php
    $estado = [
        'up'       => ['Arriba', 'exito', 'bi-check-circle-fill'],
        'down'     => ['Caído', 'peligro', 'bi-x-octagon-fill'],
        'downtime' => ['En mantención', 'aviso', 'bi-tools'],
        'sin_ip'   => ['Sin IP', 'aviso', 'bi-question-circle'],
        'ausente'  => ['No está en CheckMK', 'neutro', 'bi-dash-circle'],
        'na'       => ['Sin datos', 'neutro', 'bi-dash-circle'],
    ];
    $pr = $d['principal'];
    $tonoPct = fn($p) => $p === null ? 'neutro' : ($p >= 99.5 ? 'exito' : ($p >= 97 ? 'aviso' : 'peligro'));
@endphp
<x-panel titulo="Estado en vivo" icono="bi-broadcast-pin">
    <x-slot:acciones><span class="small" style="color:var(--vti-suave)">últimos {{ \App\Services\FichaSitio::DIAS }} días</span></x-slot:acciones>

    @if(!$d['cmk_ok'])
        <div class="alert alert-warning py-2 small mb-3"><i class="bi bi-plug me-1"></i>No se pudo leer el historial de CheckMK; se muestra solo el estado actual.</div>
    @endif

    <div class="vx-kpis" style="grid-template-columns:repeat(auto-fill, minmax(150px, 1fr))">
        @php $todos = count($d['hosts']); @endphp
        <x-kpi etiqueta="Hosts arriba" :valor="$d['arriba'] . ' / ' . $todos" icono="bi-hdd-network"
               :tono="$d['arriba'] === $todos ? 'exito' : ($d['arriba'] ? 'aviso' : 'peligro')" />
        <x-kpi etiqueta="Disponibilidad" :valor="$pr && $pr['pct'] !== null ? number_format($pr['pct'], 2) . '%' : '—'" icono="bi-activity"
               :tono="$tonoPct($pr['pct'] ?? null)" :detalle="$pr ? $pr['host'] : null" />
        <x-kpi etiqueta="Caídas" :valor="$d['caidas']" icono="bi-arrow-down-circle" :tono="$d['caidas'] ? 'aviso' : 'exito'" />
    </div>

    <ul class="vx-filas">
        @foreach($d['hosts'] as $h)
            @php [$etq, $tono, $ico] = $estado[$h['estado']] ?? $estado['na']; @endphp
            <li>
                <span class="vx-f-ico vx-chip-{{ $tono }}"><i class="bi {{ $ico }}"></i></span>
                <span class="vx-f-tx">
                    <span class="vx-f-tit font-monospace">{{ $h['host'] }}</span>
                    <span class="vx-f-det" title="{{ $h['detalle'] }}">
                        {{ collect([$h['rol'], $etq . ($h['desde'] ? ' ' . $h['desde'] : ''), $h['detalle']])->filter()->implode(' · ') }}
                    </span>
                </span>
                @if($h['pct'] !== null)
                    <span class="vx-chip vx-chip-{{ $tonoPct($h['pct']) }}" title="{{ $h['caidas'] }} caída(s) en la semana">{{ number_format($h['pct'], 2) }}%</span>
                @endif
            </li>
        @endforeach
    </ul>
</x-panel>
