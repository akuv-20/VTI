{{-- Bloque diferido de la ficha 360°: sus tickets y equipos en GLPI. --}}
@php $u = $d['usuario'] ?? null; @endphp
<x-panel titulo="Mesa de ayuda (GLPI)" icono="bi-headset">
    @if(!$d['ok'])
        <x-vacio icono="bi-plug">No se pudo consultar GLPI: {{ \Illuminate\Support\Str::limit($d['error'] ?? '', 120) }}</x-vacio>
    @elseif(!$u)
        <x-vacio icono="bi-person-dash">No hay un usuario de GLPI con ese correo.</x-vacio>
    @else
        @php $abiertos = collect($u['tickets'])->where('abierto', true); @endphp
        <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="vx-chip vx-chip-{{ $abiertos->count() ? 'aviso' : 'exito' }}"><i class="bi bi-ticket-perforated"></i>{{ $abiertos->count() }} abierto(s)</span>
            <span class="vx-chip"><i class="bi bi-calendar3"></i>{{ $u['anio'] }} ticket(s) en el último año</span>
            <span class="vx-chip"><i class="bi bi-pc-display"></i>{{ count($u['equipos']) }} equipo(s) a su nombre</span>
        </div>

        @if($u['tickets'])
        <ul class="vx-filas mb-3">
            @foreach($u['tickets'] as $t)
            <li>
                <span class="vx-f-ico" style="--k:{{ $t['abierto'] ? '#d97706' : '#16a34a' }}"><i class="bi {{ $t['abierto'] ? 'bi-hourglass-split' : 'bi-check2' }}"></i></span>
                <span class="vx-f-tx">
                    <a href="{{ $t['url'] }}" target="_blank" rel="noopener" class="vx-f-tit">#{{ $t['id'] }} · {{ $t['titulo'] }}</a>
                    <span class="vx-f-det">
                        {{ $t['fecha']->format('d-m-Y') }} · {{ $t['estado'] }}@if($t['tecnicos']) · {{ implode(', ', $t['tecnicos']) }}@endif
                    </span>
                </span>
            </li>
            @endforeach
        </ul>
        @else
            <x-vacio icono="bi-ticket-perforated">No ha pedido tickets.</x-vacio>
        @endif

        @if($u['equipos'])
        <div class="small fw-semibold text-uppercase mb-2" style="letter-spacing:.05em;color:var(--vti-suave);font-size:.68rem">Equipos en el inventario</div>
        <ul class="vx-filas">
            @foreach($u['equipos'] as $c)
            <li>
                <span class="vx-f-ico" style="--k:#0891b2"><i class="bi bi-pc-display"></i></span>
                <span class="vx-f-tx">
                    <a href="{{ $c['url'] }}" target="_blank" rel="noopener" class="vx-f-tit">{{ $c['nombre'] }}</a>
                    <span class="vx-f-det">{{ collect([$c['modelo'], $c['serial'] ? "S/N {$c['serial']}" : null])->filter()->implode(' · ') ?: '—' }}</span>
                </span>
                @if($c['estado'])<span class="vx-chip">{{ $c['estado'] }}</span>@endif
            </li>
            @endforeach
        </ul>
        @endif
    @endif
</x-panel>
