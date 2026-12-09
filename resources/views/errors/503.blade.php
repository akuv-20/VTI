{{--
    Mantenimiento (deploy/update.sh hace `artisan down` mientras actualiza).
    Se recarga sola para todos: el despliegue dura un par de minutos y quien
    caiga aquí, persona o TV, vuelve sin tocar nada.
--}}
@include('errors._pagina', [
    'codigo'   => '503',
    'titulo'   => 'Actualizando la plataforma',
    'mensaje'  => 'VTI se está actualizando y vuelve en un par de minutos.',
    'refresco' => 20,
])
