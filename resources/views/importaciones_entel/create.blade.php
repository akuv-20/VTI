@extends('layouts.app')

@section('content')
@include('importaciones._asistente', [
    'titulo'        => 'Importar factura Entel',
    'icono'         => 'bi-cloud-arrow-up-fill',
    'acepta'        => '.xls,.xlsx',
    'tipoArchivo'   => 'XLS de Entel',
    'urlPrevia'     => route('importaciones_entel.previsualizar'),
    'urlGuardar'    => route('importaciones_entel.store'),
    'urlVolver'     => route('importaciones_entel.index'),
    'conPeriodo'    => true,
    'instrucciones' => [
        'Sube el <strong>.xls</strong> tal como viene descargado desde Entel, sin cambiarle el nombre: <strong>resumen_XXXXXXXX.xls</strong>, donde XXXXXXXX es el número de factura.',
        'Se detecta solo si es <strong>Móvil</strong> (1.17882753) o <strong>BAM</strong> (1.10290392).',
        'Nada se guarda hasta que revises la vista previa y pulses «Importar».',
    ],
])
@endsection
