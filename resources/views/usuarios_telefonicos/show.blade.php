@extends('layouts.app')

{{-- Ficha 360° de una persona. Lo local se arma aquí; AD, Entra ID, GLPI y la
     línea de tiempo llegan por bloques diferidos (data-vti-carga), así que la
     página sale al tiro aunque un sistema externo tarde o no responda. --}}
@php
    $puede = fn($g) => Gate::allows($g);
    $algunAd = collect(\App\Services\FichaPersona::AD)->contains(fn($a) => Gate::allows($a[0]));
    $vinculada = $persona->correo || $persona->ad_sam;
    $activas = $local['lineas']->where('estado', 'Activo');
    $actas = $local['entregas']->count() + $local['devoluciones']->count();
    $bloque = fn($b) => route('usuarios_telefonicos.bloque', [$persona, $b]);
    $iniciales = collect(preg_split('/\s+/', trim($persona->nombre)))->filter()->take(2)->map(fn($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $dominios = collect(\App\Services\ConsolidadoAd::CONEXIONES)->map(fn($m) => trim($m['grupo'] . ' ' . $m['pais']));
@endphp

@section('content')
<div class="container-fluid vti-page">
{{-- Dentro de .vti-page: así viaja también al panel lateral. --}}
<style>
    .pf-esq { display:flex; flex-direction:column; gap:.55rem; }
    .pf-esq span { display:block; height:12px; border-radius:6px; background:var(--vti-superficie-2); animation:pf-pulso 1.2s ease-in-out infinite; }
    @keyframes pf-pulso { 50% { opacity:.45; } }
    .pf-vinc .form-label { font-size:.72rem; font-weight:600; text-transform:uppercase; letter-spacing:.05em; color:var(--vti-suave); margin-bottom:.2rem; }
    .pf-sug li form { margin-left:auto; }
</style>

    <x-encabezado :titulo="$persona->nombre" icono="bi-person-badge">
        <x-slot:insignias>
            @if($vinculada)
                <span class="vx-chip vx-chip-exito ms-2" style="vertical-align:middle"><i class="bi bi-link-45deg"></i>{{ $persona->correo ?: $persona->ad_sam }}</span>
            @else
                <span class="vx-chip vx-chip-aviso ms-2" style="vertical-align:middle"><i class="bi bi-link-45deg"></i>Sin cuentas vinculadas</span>
            @endif
        </x-slot:insignias>
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#pfVincular" aria-expanded="{{ $vinculada ? 'false' : 'true' }}">
            <i class="bi bi-link-45deg me-1"></i>{{ $vinculada ? 'Cambiar vínculo' : 'Vincular cuentas' }}
        </button>
        <a href="{{ route('usuarios_telefonicos.edit', $persona) }}" class="btn btn-warning btn-sm"><i class="bi bi-pencil-fill me-1"></i>Editar</a>
        <a href="{{ route('usuarios_telefonicos.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>

    @if(session('success'))
        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
    @endif

    {{-- ── Vínculo con sus cuentas ─────────────────────────────────────── --}}
    <div class="collapse {{ $vinculada ? '' : 'show' }} mb-3" id="pfVincular">
        <x-panel titulo="Vincular con sus cuentas" icono="bi-link-45deg" class="pf-vinc">
            <p class="small text-muted mb-3">
                Con el correo se encuentran su cuenta de Entra ID y sus tickets de GLPI; la cuenta de AD se busca por ese mismo
                correo, o se indica aquí si no lo tiene. Nada de esto modifica las cuentas: solo las asocia a esta ficha.
            </p>
            <form method="POST" action="{{ route('usuarios_telefonicos.vincular', $persona) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-5">
                    <label class="form-label" for="pfCorreo">Correo</label>
                    <input type="email" name="correo" id="pfCorreo" class="form-control form-control-sm" value="{{ old('correo', $persona->correo) }}" placeholder="nombre.apellido@empresa.com">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="pfDominio">Dominio AD</label>
                    <select name="ad_conexion" id="pfDominio" class="form-select form-select-sm">
                        <option value="">—</option>
                        @foreach(\App\Services\FichaPersona::AD as $c => $a)
                            <option value="{{ $c }}" @selected(old('ad_conexion', $persona->ad_conexion) === $c)>{{ $dominios[$c] ?? $c }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="pfSam">Usuario AD</label>
                    <input type="text" name="ad_sam" id="pfSam" class="form-control form-control-sm" value="{{ old('ad_sam', $persona->ad_sam) }}" placeholder="opcional">
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary btn-sm"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                </div>
                @if($errors->any())
                    <div class="col-12 small text-danger">{{ $errors->first() }}</div>
                @endif
            </form>

            @if($algunAd && !$vinculada)
                <div class="mt-3" data-vti-carga="{{ $bloque('sugerencias') }}">
                    <div class="small text-muted"><span class="spinner-border spinner-border-sm me-1" style="width:.75rem;height:.75rem;border-width:.1rem"></span>Buscando cuentas de AD con este nombre…</div>
                </div>
            @endif
        </x-panel>
    </div>

    {{-- ── Cifras ──────────────────────────────────────────────────────── --}}
    <div class="vx-kpis">
        <x-kpi etiqueta="Líneas activas" :valor="$activas->count()" icono="bi-sim" :tono="$activas->count() ? 'info' : 'neutro'"
               :detalle="$local['lineas']->count() > $activas->count() ? 'de ' . $local['lineas']->count() : null" />
        <x-kpi etiqueta="Equipos asignados" :valor="$local['equipos']->count()" icono="bi-phone" />
        <x-kpi etiqueta="Actas" :valor="$actas" icono="bi-file-earmark-text"
               :detalle="$actas ? $local['entregas']->count() . ' entrega · ' . $local['devoluciones']->count() . ' devolución' : null" />
        <x-kpi etiqueta="Cuenta de AD" :valor="$cuenta ? $cuenta['sam'] : '—'" icono="bi-diagram-3"
               :tono="$cuenta ? 'exito' : 'neutro'" :detalle="$cuenta ? ($dominios[$cuenta['conexion']] ?? null) : 'sin vincular'" />
    </div>

    <div class="row g-3">
        <div class="col-xl-7">

            {{-- ── Telefonía ───────────────────────────────────────────── --}}
            <x-panel titulo="Telefonía" icono="bi-phone">
                @if($local['lineas']->isEmpty() && $local['equipos']->isEmpty())
                    <x-vacio icono="bi-sim">No tiene líneas ni equipos asignados.</x-vacio>
                @else
                <ul class="vx-filas">
                    @foreach($local['lineas'] as $l)
                    <li>
                        <span class="vx-f-ico" style="--k:{{ $l->estado === 'Activo' ? 'var(--vti-marca)' : '#94a3b8' }}"><i class="bi bi-sim"></i></span>
                        <span class="vx-f-tx">
                            <a href="{{ route('lineas_telefonicas.show', $l) }}" class="vx-f-tit font-monospace" data-vti-panel>{{ $l->linea }}</a>
                            <span class="vx-f-det">
                                {{ $l->emisor->nombre ?? 'Sin emisor' }}
                                @if($l->empresa) · {{ $l->empresa->nombre }} @endif
                                @if($l->equipo) · {{ $l->equipo->modelo_completo }} @elseif($l->aparato) · {{ trim(($l->aparato->marca->nombre ?? '') . ' ' . $l->aparato->modelo) }} @endif
                            </span>
                        </span>
                        <span @class(['vx-chip', 'vx-chip-exito' => $l->estado === 'Activo'])>{{ $l->estado }}</span>
                    </li>
                    @endforeach
                    @foreach($local['equipos']->reject(fn($e) => $local['lineas']->pluck('id_equipo')->contains($e->id)) as $e)
                    <li>
                        <span class="vx-f-ico" style="--k:#7c3aed"><i class="bi bi-phone"></i></span>
                        <span class="vx-f-tx">
                            <a href="{{ route('equipos.show', $e) }}" class="vx-f-tit" data-vti-panel>{{ $e->modelo_completo }}</a>
                            <span class="vx-f-det font-monospace">IMEI {{ $e->imei ?: '—' }} · {{ $e->propiedad }}</span>
                        </span>
                        <span class="vx-chip">{{ $e->estado }}</span>
                    </li>
                    @endforeach
                </ul>
                @endif
            </x-panel>

            {{-- ── Cuentas y soporte: bloques diferidos ─────────────────── --}}
            @if($algunAd && $vinculada)
                <x-panel titulo="Active Directory" icono="bi-diagram-3" data-vti-carga="{{ $bloque('ad') }}">
                    <div class="pf-esq"><span style="width:40%"></span><span></span><span style="width:75%"></span></div>
                </x-panel>
            @endif
            @if($puede('acceso_entra') && $vinculada)
                <x-panel titulo="Entra ID · Microsoft 365" icono="bi-microsoft" data-vti-carga="{{ $bloque('entra') }}">
                    <div class="pf-esq"><span style="width:40%"></span><span></span><span style="width:75%"></span></div>
                </x-panel>
            @endif
            @if($puede('acceso_asistencia') && $vinculada)
                <x-panel titulo="Mesa de ayuda (GLPI)" icono="bi-headset" data-vti-carga="{{ $bloque('glpi') }}">
                    <div class="pf-esq"><span style="width:40%"></span><span></span><span style="width:75%"></span></div>
                </x-panel>
            @endif
        </div>

        <div class="col-xl-5">
            <x-panel titulo="Línea de tiempo" icono="bi-clock-history" data-vti-carga="{{ $bloque('linea') }}">
                <div class="pf-esq"><span style="width:30%"></span><span></span><span style="width:85%"></span><span style="width:60%"></span></div>
            </x-panel>
        </div>
    </div>
</div>
@endsection
