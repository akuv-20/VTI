@extends('layouts.app')

@section('content')
<div class="container-fluid vti-page">
    <div class="vti-page-header mb-3">
        <h4 class="mb-0"><i class="bi bi-key-fill me-2 text-primary"></i>Licencias</h4>
    </div>
    <div class="alert alert-danger">
        <i class="bi bi-exclamation-triangle me-1"></i>
        No se pudo leer el GLPI de Unifrutti. Revisa la conexión en Admin → Configuración.
        <div class="small mt-1 text-break">{{ $detalle }}</div>
    </div>
</div>
@endsection
