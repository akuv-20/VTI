{{--
    Error del servidor. Solo las pantallas sin interacción (muro, mapa TV,
    monitor de asistencia) reintentan solas: una persona que cae aquí tras
    enviar un formulario no debe ver la página recargarse en bucle.
--}}
@php
    $pantalla = request()->isMethod('get') && request()->is(
        'monitoreo/tv/*', 'asistencia/tv/*', 'admin/monitoreo/muro', 'asistencia/monitor'
    );
@endphp
@include('errors._pagina', [
    'codigo'   => '500',
    'titulo'   => 'Algo falló en el servidor',
    'mensaje'  => $pantalla ? 'La pantalla se recupera sola en cuanto el servidor responda.'
                            : 'Ocurrió un error inesperado. Si se repite, avísale al equipo de TI.',
    'refresco' => $pantalla ? 60 : null,
])
