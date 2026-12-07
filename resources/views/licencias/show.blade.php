@extends('layouts.app')

@section('content')
<style>
    .ls-card { border:0; border-radius:.75rem; box-shadow:0 1px 3px rgba(15,23,42,.08); }
    .ls-card .card-header { background:var(--vti-superficie, #fff); font-weight:600; border-bottom:1px solid #eef2f7; padding:.6rem 1rem; }
    .ls-dato dt { font-size:.75rem; color:var(--vti-suave, #64748b); font-weight:500; text-transform:uppercase; letter-spacing:.03em; }
    .ls-dato dd { margin-bottom:.85rem; font-weight:500; color:var(--vti-tinta, #0f172a); word-break:break-word; }
    .ls-grande { font-size:2rem; font-weight:700; line-height:1; }
    .ls-barra { height:.5rem; background:#e2e8f0; border-radius:1rem; overflow:hidden; }
    .ls-barra > span { display:block; height:100%; }
    .ls-doc { display:flex; align-items:center; gap:.6rem; padding:.5rem 0; border-bottom:1px solid var(--vti-borde, #f1f5f9); }
    .ls-doc:last-child { border-bottom:0; }
    .ls-doc i { font-size:1.3rem; color:var(--vti-suave, #64748b); }
    .ls-clave { font-family:ui-monospace, SFMono-Regular, Consolas, monospace; background:var(--vti-superficie-2, #f1f5f9); padding:.1rem .4rem; border-radius:.3rem; }
</style>

@php
    $estados = \App\Services\LicenciasGlpi::ESTADOS;
    $colores = ['vencida' => '#dc2626', 'por_vencer' => '#d97706', 'vigente' => '#16a34a', 'perpetua' => '#64748b'];
    $fecha = fn($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d-m-Y') : '—';
    $duracion = $l['meses'] ? ($l['meses'] % 12 === 0 ? ($l['meses'] / 12) . ($l['meses'] === 12 ? ' año' : ' años') : $l['meses'] . ' meses') : null;
@endphp

<div class="container-fluid vti-page">
    <div class="vti-page-header mb-3 d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
            <a href="{{ route('licencias.index') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Licencias</a>
            <h4 class="mb-0 mt-1">{{ $l['nombre'] }}
                <span class="badge text-bg-{{ $estados[$l['estado']][1] }} align-middle fs-6 ms-1">{{ $estados[$l['estado']][0] }}</span>
            </h4>
            <small class="text-muted">{{ collect([$l['producto'], $l['fabricante']])->filter()->implode(' · ') }}</small>
        </div>
        <a href="{{ $urlGlpi }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i>Ver en GLPI</a>
        <a href="{{ route('licencias.create', ['renovar' => $l['id']]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-repeat me-1"></i>Renovar</a>
        <a href="{{ route('licencias.edit', $l['id']) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil me-1"></i>Editar</a>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card ls-card mb-3">
                <div class="card-body">
                    <div class="row g-3 align-items-center">
                        <div class="col-sm-3 text-center">
                            <div class="ls-grande">{{ number_format($l['cantidad'], 0, ',', '.') }}</div>
                            <div class="small text-muted">{{ $l['cantidad'] === 1 ? 'licencia' : 'licencias' }}</div>
                        </div>
                        <div class="col-sm-9">
                            @if($l['vence'])
                                <div class="d-flex justify-content-between small mb-1">
                                    <span>{{ $fecha($l['inicio']) }}</span>
                                    <span class="fw-semibold">
                                        @if($l['dias'] < 0) Venció hace {{ abs($l['dias']) }} {{ abs($l['dias']) === 1 ? 'día' : 'días' }}
                                        @elseif($l['dias'] === 0) Vence hoy
                                        @else Quedan {{ $l['dias'] }} {{ $l['dias'] === 1 ? 'día' : 'días' }}
                                        @endif
                                    </span>
                                    <span>{{ $fecha($l['vence']) }}</span>
                                </div>
                                <div class="ls-barra"><span style="width:{{ $l['avance'] ?? 100 }}%; background:{{ $colores[$l['estado']] }}"></span></div>
                                @if($duracion)<div class="small text-muted mt-1">Período de {{ $duracion }}</div>@endif
                            @else
                                <div class="text-muted"><i class="bi bi-infinity me-1"></i>Licencia sin vencimiento</div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="card ls-card mb-3">
                <div class="card-header"><i class="bi bi-info-circle me-1 text-primary"></i>Datos</div>
                <div class="card-body">
                    <dl class="row ls-dato mb-0">
                        <div class="col-md-4"><dt>Producto</dt><dd>{{ $l['producto'] ?? '—' }}</dd></div>
                        <div class="col-md-4"><dt>Fabricante</dt><dd>{{ $l['fabricante'] ?? '—' }}</dd></div>
                        <div class="col-md-4"><dt>Tipo</dt><dd>{{ $l['tipo'] ?? '—' }}</dd></div>
                        <div class="col-md-4"><dt>Clave / serial</dt><dd>@if($l['serial'])<span class="ls-clave">{{ $l['serial'] }}</span>@else — @endif</dd></div>
                        <div class="col-md-4"><dt>Contrato o registro</dt><dd>{{ $l['contrato'] ?: '—' }}</dd></div>
                        <div class="col-md-4"><dt>Inicio</dt><dd>{{ $fecha($l['inicio']) }}</dd></div>
                        <div class="col-md-4"><dt>Vencimiento</dt><dd>{{ $fecha($l['vence']) }}</dd></div>
                        <div class="col-12"><dt>Ubicación</dt><dd>{{ $l['ubicacion_ruta'] ?? '—' }}</dd></div>
                    </dl>
                </div>
            </div>

            <div class="card ls-card mb-3">
                <div class="card-header"><i class="bi bi-receipt me-1 text-primary"></i>Compra</div>
                <div class="card-body">
                    <dl class="row ls-dato mb-0">
                        <div class="col-md-4"><dt>Proveedor</dt><dd>{{ $l['proveedor'] ?? '—' }}</dd></div>
                        <div class="col-md-4"><dt>Fecha de compra</dt><dd>{{ $fecha($l['compra']) }}</dd></div>
                        <div class="col-md-4"><dt>Costo</dt><dd>{{ $l['costo'] !== null ? '$' . number_format($l['costo'], fmod($l['costo'], 1) ? 2 : 0, ',', '.') : '—' }}</dd></div>
                        <div class="col-md-4"><dt>Orden de compra</dt><dd>{{ $l['orden'] ?: '—' }}</dd></div>
                        <div class="col-md-4"><dt>Factura</dt><dd>{{ $l['factura'] ?: '—' }}</dd></div>
                    </dl>
                </div>
            </div>

            @if($l['comentario'])
                <div class="card ls-card mb-3">
                    <div class="card-header"><i class="bi bi-chat-left-text me-1 text-primary"></i>Notas</div>
                    <div class="card-body" style="white-space:pre-line">{{ $l['comentario'] }}</div>
                </div>
            @endif
        </div>

        <div class="col-xl-4">
            <div class="card ls-card mb-3">
                <div class="card-header"><i class="bi bi-paperclip me-1 text-primary"></i>Documentos</div>
                <div class="card-body">
                    @forelse($l['documentos'] as $d)
                        <div class="ls-doc">
                            <i class="bi {{ str_contains((string) $d['mime'], 'pdf') ? 'bi-file-earmark-pdf' : (str_starts_with((string) $d['mime'], 'image/') ? 'bi-file-earmark-image' : 'bi-file-earmark') }}"></i>
                            <div class="flex-grow-1 small">
                                <a href="{{ \App\Services\LicenciasGlpi::urlDocumento($d['id']) }}" target="_blank" rel="noopener">{{ $d['filename'] ?: $d['name'] }}</a>
                                <div class="text-muted">{{ $fecha($d['date_creation']) }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="small text-muted">Sin documentos adjuntos.</div>
                    @endforelse

                    <form method="POST" action="{{ route('licencias.documento', $l['id']) }}" enctype="multipart/form-data" class="mt-3">
                        @csrf
                        <div class="input-group input-group-sm">
                            <input type="file" name="documento" class="form-control" required accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.txt,.zip">
                            <button class="btn btn-outline-primary"><i class="bi bi-upload"></i></button>
                        </div>
                        <div class="small text-muted mt-1">Los documentos se abren en GLPI (pide iniciar sesión allá).</div>
                    </form>
                </div>
            </div>

            <div class="card ls-card mb-3">
                <div class="card-body small text-muted">
                    <div>Registrada: {{ $l['creada'] ? \Illuminate\Support\Carbon::parse($l['creada'])->format('d-m-Y H:i') : '—' }}</div>
                    <div>Última modificación: {{ $l['modificada'] ? \Illuminate\Support\Carbon::parse($l['modificada'])->format('d-m-Y H:i') : '—' }}</div>
                    <div class="mt-1">El historial completo (quién hizo cada cambio) está en GLPI.</div>
                </div>
            </div>

            <form method="POST" action="{{ route('licencias.destroy', $l['id']) }}"
                  onsubmit="return confirm('¿Enviar «{{ addslashes($l['nombre']) }}» a la papelera de GLPI? Se puede restaurar desde GLPI.')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-trash me-1"></i>Enviar a la papelera</button>
            </form>
        </div>
    </div>
</div>
@endsection
