@extends('layouts.app')

{{-- Ficha 360° de un sitio, de solo lectura: lo que es (datos, equipos, fotos)
     y cómo está (CheckMK). Los datos se cambian en la ficha de edición
     (admin.sitios.show). Lo de CheckMK llega por bloques diferidos. --}}
@php
    use App\Models\Sitio;
    $c  = $sitio->completitud;
    $cc = $c >= 80 ? 'exito' : ($c >= 40 ? 'aviso' : 'peligro');
    $hosts = $sitio->todosLosHosts();
    $fotos = $sitio->fotos->sortByDesc(fn($f) => $sitio->portada && $f->id === $sitio->portada->id)->take(8);
    $bloque = fn($b) => route('admin.sitios.resumen.bloque', [$sitio, $b]);
@endphp

@section('content')
<div class="container-fluid vti-page">
<style>
    .sr-esq { display:flex; flex-direction:column; gap:.55rem; }
    .sr-esq span { display:block; height:12px; border-radius:6px; background:var(--vti-superficie-2); animation:sr-pulso 1.2s ease-in-out infinite; }
    @keyframes sr-pulso { 50% { opacity:.45; } }
    .sr-fotos { display:grid; grid-template-columns:repeat(auto-fill, minmax(110px, 1fr)); gap:.5rem; }
    .sr-fotos a { display:block; aspect-ratio:4/3; border-radius:10px; overflow:hidden; background:var(--vti-superficie-2); }
    .sr-fotos img { width:100%; height:100%; object-fit:cover; transition:transform .2s; }
    .sr-fotos a:hover img { transform:scale(1.04); }
</style>

    <x-encabezado :titulo="$sitio->titulo" :icono="$sitio->icono">
        <x-slot:insignias>
            <span class="vx-chip ms-2" style="--k:{{ $sitio->estado_enlace_color }};vertical-align:middle">{{ $sitio->estado_enlace_label }}</span>
        </x-slot:insignias>
        @if($sitio->maps_link)
            <a href="{{ $sitio->maps_link }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-geo-alt me-1"></i>Mapa</a>
        @endif
        @if($sitio->mapa && auth()->user()->tieneAcceso('admin.monitoreo.mapas.show'))
            <a href="{{ route('admin.monitoreo.mapas.show', $sitio->mapa) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-diagram-3 me-1"></i>Mapa de red</a>
        @endif
        <a href="{{ route('admin.sitios.show', $sitio) }}" class="btn btn-warning btn-sm"><i class="bi bi-pencil-fill me-1"></i>Editar ficha</a>
        <a href="{{ route('admin.sitios.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
    </x-encabezado>

    {{-- ── Cifras de la ficha ──────────────────────────────────────────── --}}
    <div class="vx-kpis">
        <x-kpi etiqueta="Ficha completa" :valor="$c . '%'" icono="bi-clipboard-check" :tono="$cc"
               :detalle="$sitio->faltantes() ? count($sitio->faltantes()) . ' dato(s) por completar' : null" />
        <x-kpi etiqueta="Hosts en CheckMK" :valor="count($hosts)" icono="bi-hdd-network" :tono="count($hosts) ? 'info' : 'neutro'" />
        <x-kpi etiqueta="Equipos de red" :valor="$sitio->equipos->count()" icono="bi-router" />
        <x-kpi etiqueta="Fotos" :valor="$sitio->fotos->count()" icono="bi-images" />
    </div>

    <div class="row g-3">
        <div class="col-xl-7">

            {{-- ── Estado en vivo (CheckMK): diferido ──────────────────── --}}
            @if($hosts)
                <x-panel titulo="Estado en vivo" icono="bi-broadcast-pin" data-vti-carga="{{ $bloque('vivo') }}">
                    <div class="sr-esq"><span style="width:35%"></span><span></span><span style="width:70%"></span></div>
                </x-panel>
            @else
                <x-panel titulo="Estado en vivo" icono="bi-broadcast-pin">
                    <x-vacio icono="bi-plug">Este sitio no tiene hosts de CheckMK asociados. Se agregan en la ficha de edición.</x-vacio>
                </x-panel>
            @endif

            {{-- ── Datos ───────────────────────────────────────────────── --}}
            <x-panel titulo="Datos del sitio" icono="bi-card-text">
                <x-datos>
                    <x-dato etiqueta="Tipo">{{ $sitio->tipo_label }}</x-dato>
                    <x-dato etiqueta="País">{{ $sitio->bandera }} {{ $sitio->pais_label }}</x-dato>
                    <x-dato etiqueta="Zona">{{ $sitio->zona?->nombre }}</x-dato>
                    <x-dato etiqueta="Comuna">{{ collect([$sitio->comuna, $sitio->region])->filter()->implode(', ') }}</x-dato>
                    <x-dato etiqueta="Empresa">{{ $sitio->empresa?->nombre }}</x-dato>
                    <x-dato etiqueta="Código" mono>{{ $sitio->codigo }}</x-dato>
                    <x-dato etiqueta="Encargado">
                        {{ $sitio->encargado_nombre }}
                        @if($sitio->encargado_telefono)<div class="fw-normal small"><a href="tel:{{ $sitio->encargado_telefono }}" class="text-decoration-none">{{ $sitio->encargado_telefono }}</a></div>@endif
                        @if($sitio->encargado_email)<div class="fw-normal small"><a href="mailto:{{ $sitio->encargado_email }}" class="text-decoration-none">{{ $sitio->encargado_email }}</a></div>@endif
                    </x-dato>
                    <x-dato etiqueta="Técnico a cargo">{{ $sitio->tecnico?->name }}</x-dato>
                    <x-dato etiqueta="Enlace">{{ Sitio::ENLACE_TIPOS[$sitio->enlace_tipo] ?? $sitio->enlace_tipo }}</x-dato>
                    <x-dato etiqueta="Proveedor">{{ $sitio->isp?->nombre }}</x-dato>
                    <x-dato etiqueta="Ancho de banda">{{ $sitio->ancho_banda }}</x-dato>
                    <x-dato etiqueta="N° de servicio" mono>{{ $sitio->num_servicio }}</x-dato>
                    <x-dato etiqueta="IP pública" mono>{{ $sitio->ip_publica }}</x-dato>
                    <x-dato etiqueta="Subred / gateway" mono>{{ collect([$sitio->subred, $sitio->gateway])->filter()->implode(' · ') }}</x-dato>
                    <x-dato etiqueta="VPN">{{ $sitio->vpn === null ? '' : ($sitio->vpn ? 'Sí' . ($sitio->vpn_detalle ? " · {$sitio->vpn_detalle}" : '') : 'No') }}</x-dato>
                    <x-dato etiqueta="Instalación">{{ $sitio->fecha_instalacion?->format('d-m-Y') }}</x-dato>
                    @if($sitio->notas)<x-dato etiqueta="Notas" ancho="completo">{{ $sitio->notas }}</x-dato>@endif
                </x-datos>
            </x-panel>

            {{-- ── Equipamiento ────────────────────────────────────────── --}}
            <x-panel titulo="Equipamiento de red" icono="bi-hdd-network">
                @if($sitio->equipos->isEmpty())
                    <x-vacio icono="bi-router">Sin equipos registrados.</x-vacio>
                @else
                <ul class="vx-filas">
                    @foreach($sitio->equipos as $eq)
                    <li>
                        <span class="vx-f-ico"><i class="bi {{ $eq->icono }}"></i></span>
                        <span class="vx-f-tx">
                            <span class="vx-f-tit">{{ $eq->nombre ?: $eq->tipo_label }}</span>
                            <span class="vx-f-det">
                                {{ collect([$eq->nombre ? $eq->tipo_label : null, $eq->marca_modelo, $eq->ip_gestion])->filter()->implode(' · ') ?: '—' }}
                            </span>
                        </span>
                        @if($eq->estado)<span class="vx-chip" style="--k:{{ $eq->estado_color }}">{{ $eq->estado_label }}</span>@endif
                    </li>
                    @endforeach
                </ul>
                @endif
            </x-panel>

            {{-- ── Fotos ───────────────────────────────────────────────── --}}
            @if($fotos->isNotEmpty())
            <x-panel titulo="Fotos" icono="bi-images">
                @if($sitio->fotos->count() > $fotos->count())
                    <x-slot:acciones><a href="{{ route('admin.sitios.show', $sitio) }}#fotos" class="small text-decoration-none">ver las {{ $sitio->fotos->count() }}</a></x-slot:acciones>
                @endif
                <div class="sr-fotos">
                    @foreach($fotos as $f)
                        @if($f->url)
                        <a href="{{ $f->url }}" target="_blank" rel="noopener" title="{{ $f->categoria_label }}">
                            <img src="{{ $f->thumb_url ?: $f->url }}" alt="{{ $f->categoria_label }}" loading="lazy">
                        </a>
                        @endif
                    @endforeach
                </div>
            </x-panel>
            @endif
        </div>

        <div class="col-xl-5">
            <x-panel titulo="Línea de tiempo" icono="bi-clock-history" data-vti-carga="{{ $bloque('linea') }}">
                <div class="sr-esq"><span style="width:30%"></span><span></span><span style="width:85%"></span><span style="width:60%"></span></div>
            </x-panel>
        </div>
    </div>
</div>
@endsection
