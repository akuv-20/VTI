@extends('layouts.app')

{{-- Vinculación en lote: el correo de cada persona sin vínculo, propuesto
     cruzando su nombre con AD. Nada se guarda hasta pulsar «Vincular». --}}
@php
    $dominios = collect(\App\Services\ConsolidadoAd::CONEXIONES)->map(fn($m) => trim($m['grupo'] . ' ' . $m['pais']));
    $np = count($p['propuestas']); $nd = count($p['dudosas']); $ns = count($p['sin_candidato']);
@endphp

@section('content')
<div class="container-fluid vti-page">
<style>
    .vl-tabla { width:100%; font-size:.84rem; }
    .vl-tabla th { font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--vti-suave);
                   padding:.5rem .6rem; border-bottom:1px solid var(--vti-borde); white-space:nowrap; }
    .vl-tabla td { padding:.5rem .6rem; border-bottom:1px solid var(--vti-borde); vertical-align:top; }
    .vl-tabla tr:last-child td { border-bottom:0; }
    .vl-tabla .vl-ad { color:var(--vti-suave); font-size:.76rem; }
    .vl-op { display:flex; align-items:flex-start; gap:.45rem; margin-bottom:.3rem; cursor:pointer; }
    .vl-op input { margin-top:.2rem; }
    .vl-pie { position:sticky; bottom:0; z-index:5; display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; margin-top:1rem;
              padding:.7rem 1rem; border-radius:12px; background:var(--vti-superficie); border:1px solid var(--vti-borde);
              box-shadow:0 -6px 18px -10px rgba(15,23,42,.25); }
    .vl-nombres { columns:3 220px; font-size:.82rem; margin:0; padding-left:1rem; }
</style>

    <x-encabezado titulo="Vincular personas con AD" icono="bi-link-45deg">
        <a href="{{ route('usuarios_telefonicos.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>

    @if(session('success'))
        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
    @endif
    @foreach($p['errores'] as $c => $e)
        <div class="alert alert-warning py-2 small"><i class="bi bi-plug me-1"></i>No se pudo leer {{ $dominios[$c] ?? $c }}: {{ \Illuminate\Support\Str::limit($e, 140) }}</div>
    @endforeach

    <p class="small text-muted" style="max-width:820px">
        Se cruza el nombre de cada persona sin vínculo con las cuentas de AD de
        {{ collect($conexiones)->map(fn($c) => $dominios[$c] ?? $c)->implode(', ') }}.
        Se guarda solo el <b>correo</b>: así la ficha sigue funcionando cuando se unifiquen los dominios y los GLPI,
        porque vuelve a encontrar la cuenta por ese correo, esté donde esté. Las personas ya vinculadas no se tocan.
    </p>

    <div class="vx-kpis">
        <x-kpi etiqueta="Propuestas" :valor="$np" icono="bi-check2-circle" tono="exito" detalle="una sola cuenta calza" />
        <x-kpi etiqueta="Dudosas" :valor="$nd" icono="bi-question-circle" :tono="$nd ? 'aviso' : 'neutro'" detalle="elegir a mano" />
        <x-kpi etiqueta="Sin candidato" :valor="$ns" icono="bi-person-dash" />
        <x-kpi etiqueta="Omitidas" :valor="$p['omitidas']" icono="bi-slash-circle" detalle="no parecen personas" />
    </div>

    <form method="POST" action="{{ route('usuarios_telefonicos.vincular_lote.guardar') }}" id="vlForm">
        @csrf

        <x-panel titulo="Propuestas" icono="bi-check2-circle" :relleno="false">
            <x-slot:acciones>
                @if($np)
                <label class="small d-flex align-items-center gap-1 mb-0" style="cursor:pointer">
                    <input type="checkbox" id="vlTodas" checked> Marcar todas
                </label>
                @endif
            </x-slot:acciones>
            @if(!$np)
                <x-vacio icono="bi-check2-all">No hay propuestas: o ya están todas vinculadas o ningún nombre calza con una sola cuenta.</x-vacio>
            @else
            <div class="table-responsive">
            <table class="vl-tabla">
                <thead><tr><th style="width:36px"></th><th>Persona</th><th>Correo propuesto</th><th>Cuenta de AD</th></tr></thead>
                <tbody>
                @foreach($p['propuestas'] as $f)
                <tr>
                    <td><input type="checkbox" class="form-check-input vl-check" name="vincular[{{ $f['id'] }}]" value="{{ $f['correo'] }}" @checked(collect($f['cuentas'])->contains('activa', true)) aria-label="Vincular a {{ $f['nombre'] }}"></td>
                    <td>
                        <a href="{{ route('usuarios_telefonicos.show', $f['id']) }}" class="text-decoration-none fw-semibold" target="_blank">{{ $f['nombre'] }}</a>
                        @if($f['activas'])<div class="vl-ad">{{ $f['activas'] }} línea(s) activa(s)</div>@endif
                    </td>
                    <td class="font-monospace">{{ $f['correo'] }}</td>
                    <td>
                        @foreach($f['cuentas'] as $c)
                            <div>{{ $c['nombre'] }} <span class="vl-ad font-monospace">({{ $c['sam'] }})</span></div>
                            <div class="vl-ad">{{ $dominios[$c['conexion']] ?? $c['dominio'] }}@unless($c['activa']) · <b>deshabilitada</b>@endunless</div>
                        @endforeach
                    </td>
                </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            @endif
        </x-panel>

        @if($nd)
        <x-panel titulo="Dudosas: más de un correo posible" icono="bi-question-circle" :relleno="false">
            <div class="table-responsive">
            <table class="vl-tabla">
                <thead><tr><th>Persona</th><th>Elegir</th></tr></thead>
                <tbody>
                @foreach($p['dudosas'] as $f)
                <tr>
                    <td style="width:32%">
                        <a href="{{ route('usuarios_telefonicos.show', $f['id']) }}" class="text-decoration-none fw-semibold" target="_blank">{{ $f['nombre'] }}</a>
                        @if($f['activas'])<div class="vl-ad">{{ $f['activas'] }} línea(s) activa(s)</div>@endif
                    </td>
                    <td>
                        <label class="vl-op"><input type="radio" class="form-check-input" name="vincular[{{ $f['id'] }}]" value="" @checked(!$f['sugerido'])> <span class="vl-ad">Ninguna (dejar sin vincular)</span></label>
                        @foreach($f['opciones'] as $o)
                        <label class="vl-op">
                            <input type="radio" class="form-check-input" name="vincular[{{ $f['id'] }}]" value="{{ $o['correo'] }}" @checked($f['sugerido'] === $o['correo'])>
                            <span>
                                <span class="font-monospace">{{ $o['correo'] }}</span>
                                @if($f['sugerido'] === $o['correo'])<span class="vx-chip vx-chip-info ms-1">correo corporativo</span>@endif
                                @foreach($o['cuentas'] as $c)
                                    <span class="vl-ad d-block">{{ $c['nombre'] }} ({{ $c['sam'] }}) · {{ $dominios[$c['conexion']] ?? $c['dominio'] }}@unless($c['activa']) · deshabilitada @endunless</span>
                                @endforeach
                            </span>
                        </label>
                        @endforeach
                    </td>
                </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </x-panel>
        @endif

        @if($ns)
        <x-panel titulo="Sin candidato en AD" icono="bi-person-dash">
            <p class="small text-muted mb-2">Su nombre no calza con ninguna cuenta (puede estar escrito distinto, o no tener cuenta). Se vinculan a mano desde su ficha.</p>
            <ul class="vl-nombres">
                @foreach($p['sin_candidato'] as $f)
                    <li><a href="{{ route('usuarios_telefonicos.show', $f['id']) }}" class="text-decoration-none" target="_blank">{{ $f['nombre'] }}</a></li>
                @endforeach
            </ul>
        </x-panel>
        @endif

        @if($np || $nd)
        <div class="vl-pie">
            <span class="small" id="vlCuenta"></span>
            <button class="btn btn-primary btn-sm ms-auto" id="vlGuardar"><i class="bi bi-link-45deg me-1"></i>Vincular</button>
        </div>
        @endif
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('vlForm');
    if (!form) return;
    const cuenta = document.getElementById('vlCuenta'), boton = document.getElementById('vlGuardar');
    const contar = () => {
        const n = form.querySelectorAll('.vl-check:checked').length
                + [...form.querySelectorAll('input[type=radio]:checked')].filter(r => r.value).length;
        if (cuenta) cuenta.textContent = n ? `Se vincularán ${n} persona(s) con su correo.` : 'No hay nadie marcado.';
        if (boton) boton.disabled = !n;
    };
    document.getElementById('vlTodas')?.addEventListener('change', e => {
        form.querySelectorAll('.vl-check').forEach(c => c.checked = e.target.checked);
        contar();
    });
    form.addEventListener('change', contar);
    contar();
})();
</script>
@endpush
