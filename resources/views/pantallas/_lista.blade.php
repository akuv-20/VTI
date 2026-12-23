{{-- Tabla de pantallas; la página la pide aparte y la refresca sola. --}}
@php
    $hosts = [
        'up'       => ['exito',   'Responde'],
        'down'     => ['peligro', 'No responde'],
        'downtime' => ['aviso',   'En mantención'],
        'ausente'  => ['aviso',   'No está en CheckMK'],
    ];
@endphp
<div class="vx-kpis">
    <x-kpi etiqueta="Mostrando bien" :valor="$cuenta['ok'] ?? 0" tono="exito" icono="bi-check-circle" />
    <x-kpi etiqueta="Con problemas" :valor="$cuenta['problema'] ?? 0" tono="aviso" icono="bi-exclamation-triangle" />
    <x-kpi etiqueta="Sin señal" :valor="$cuenta['sin_senal'] ?? 0" tono="peligro" icono="bi-wifi-off" />
    <x-kpi etiqueta="Por instalar" :valor="$cuenta['pendiente'] ?? 0" icono="bi-download" />
</div>

@unless($cmk)
    <div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle me-1"></i>CheckMK no responde: el estado de las pantallas sí está al día, porque lo informa cada equipo.</div>
@endunless

<div class="vti-table-wrapper">
    <table class="vti-table">
        <thead>
            <tr>
                <th>Pantalla</th>
                <th>Estado</th>
                <th>Qué muestra</th>
                <th>CheckMK</th>
                <th>Equipo</th>
                <th>Última señal</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($filas as $f)
            @php ['p' => $p, 'host' => $host, 'estado' => $e] = $f; @endphp
            <tr>
                <td class="fw-semibold">{{ $p->nombre }}@if($p->lugar)<span class="pn-sub fw-normal">{{ $p->lugar }}</span>@endif</td>
                <td>
                    <span class="vx-chip vx-chip-{{ $e['tono'] }}"><i class="bi {{ $e['icono'] }}"></i>{{ $e['texto'] }}</span>
                    @if($e['detalle'])<span class="pn-sub">{{ $e['detalle'] }}</span>@endif
                    @if($p->reaperturas && $p->conSenal())
                        <span class="pn-sub" title="Desde que encendió el equipo"><i class="bi bi-arrow-clockwise"></i>
                            Se reabrió {{ $p->reaperturas }} {{ $p->reaperturas === 1 ? 'vez' : 'veces' }}@if($p->reabierto_at), la última {{ $p->reabierto_at->locale('es')->diffForHumans() }}@endif: {{ $p->reapertura_motivo }}</span>
                    @endif
                </td>
                <td class="pn-web">
                    {{ $p->destino_texto }}
                    @if($p->desviada && $p->url_mostrada && $p->conSenal())<span class="pn-sub">Ahora está en {{ $p->url_mostrada }}</span>@endif
                </td>
                <td>
                    @if(!$p->host_checkmk)
                        <span class="text-muted">—</span>
                    @else
                        @isset($hosts[$host])<span class="vx-chip vx-chip-{{ $hosts[$host][0] }}">{{ $hosts[$host][1] }}</span>@endisset
                        <span class="pn-sub">{{ $p->host_checkmk }}</span>
                    @endif
                </td>
                <td>
                    @if($p->visto_at)
                        {{ $p->equipo ?? '—' }}
                        <span class="pn-sub">{{ $p->ip }}@if($p->sistema) · {{ $p->sistema }}@endif</span>
                        @if($p->agenteAntiguo())<span class="pn-sub" title="Vuelve a instalarlo para actualizarlo"><i class="bi bi-arrow-up-circle"></i> Agente antiguo</span>@endif
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="text-nowrap">
                    @if($p->visto_at)
                        <span title="{{ $p->visto_at->format('d-m-Y H:i:s') }}">{{ $p->visto_at->locale('es')->diffForHumans() }}</span>
                        @if($p->encendido_at && $p->conSenal())<span class="pn-sub">Encendido {{ $p->encendido_at->locale('es')->diffForHumans() }}</span>@endif
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td>
                    <div class="vti-actions">
                        <a href="{{ route('pantallas.edit', $p) }}" class="vti-btn-edit" title="Editar o cambiar la web"><i class="bi bi-pencil-fill"></i></a>
                        <a href="{{ route('pantallas.instalacion', $p) }}" class="vti-btn-view" title="Instalar en el equipo"><i class="bi bi-download"></i></a>
                        <form method="POST" action="{{ route('pantallas.destroy', $p) }}" class="d-inline" data-nombre="{{ $p->nombre }}"
                              onsubmit="return confirm('¿Eliminar la pantalla «' + this.dataset.nombre + '»? El equipo dejará de recibir cambios.')">
                            @csrf @method('DELETE')
                            <button class="vti-btn-delete" title="Eliminar"><i class="bi bi-trash-fill"></i></button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr class="vti-empty"><td colspan="7">Todavía no hay pantallas.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
