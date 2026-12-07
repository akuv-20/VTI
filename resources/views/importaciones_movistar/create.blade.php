@extends('layouts.app')

@section('content')
@include('importaciones._asistente', [
    'titulo'        => 'Importar factura Movistar',
    'icono'         => 'bi-cloud-arrow-up-fill',
    'acepta'        => '.zip',
    'tipoArchivo'   => 'ZIP de Movistar',
    'urlPrevia'     => route('importaciones_movistar.previsualizar'),
    'urlGuardar'    => route('importaciones_movistar.store'),
    'urlVolver'     => route('importaciones_movistar.index'),
    'conPeriodo'    => false,
    'instrucciones' => [
        'Sube el <strong>ZIP</strong> tal como viene descargado desde Movistar.',
        'Folio, emisión y período se leen del archivo; se detecta solo si es <strong>Móvil</strong> (35626534) o <strong>BAM</strong> (11502573).',
        'Nada se guarda hasta que revises la vista previa y pulses «Importar».',
    ],
])
@endsection
