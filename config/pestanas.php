<?php

/*
|--------------------------------------------------------------------------
| Pestañas de las secciones
|--------------------------------------------------------------------------
| Pantallas hermanas que en el menú lateral son una sola entrada y, adentro,
| se recorren con pestañas (layouts/app.blade.php). No cambian rutas ni
| permisos: cada pestaña apunta a una ruta que ya existe y se muestra solo si
| el usuario tiene acceso a ella.
|
| Por sección:
|   nombre → cómo se ve en la paleta Ctrl+K, junto a cada pestaña
|   menu  → rutas en que la entrada del menú queda marcada (Str::is).
|   tabs  → ruta    destino de la pestaña (y del menú, si es la primera permitida)
|           texto, icono
|           activo  rutas en que la pestaña se marca y en que se ve la barra
|           gate    (opcional) gate que la habilita; sin él, tieneAcceso(ruta)
|
| La barra aparece solo si al usuario le quedan dos pestañas o más.
*/

return [

    'facturas' => [
        'nombre' => 'Facturación · Facturas',
        'menu' => ['facturas.*'],
        'tabs' => [
            ['ruta' => 'facturas.pendientes',        'texto' => 'Pendientes',           'icono' => 'bi-hourglass-split', 'activo' => ['facturas.pendientes']],
            ['ruta' => 'facturas.index',             'texto' => 'Todas',                'icono' => 'bi-receipt',         'activo' => ['facturas.index']],
            ['ruta' => 'facturas.resumen',           'texto' => 'Resumen por cuenta',   'icono' => 'bi-bar-chart-line',  'activo' => ['facturas.resumen']],
            ['ruta' => 'facturas.resumen_servicios', 'texto' => 'Resumen por servicio', 'icono' => 'bi-grid-3x3-gap',    'activo' => ['facturas.resumen_servicios']],
        ],
    ],

    'catalogos_facturacion' => [
        'nombre' => 'Facturación · Catálogos',
        'menu' => ['servicios.*', 'familias.*', 'empresas.*', 'companias.*', 'cuentas_contables.*'],
        'tabs' => [
            ['ruta' => 'servicios.index',         'texto' => 'Servicios',         'icono' => 'bi-grid',              'activo' => ['servicios.index']],
            ['ruta' => 'familias.index',          'texto' => 'Familias',          'icono' => 'bi-collection',        'activo' => ['familias.index']],
            ['ruta' => 'empresas.index',          'texto' => 'Empresas',          'icono' => 'bi-building',          'activo' => ['empresas.index']],
            ['ruta' => 'companias.index',         'texto' => 'Compañías',         'icono' => 'bi-buildings',         'activo' => ['companias.index']],
            ['ruta' => 'cuentas_contables.index', 'texto' => 'Cuentas contables', 'icono' => 'bi-journal-bookmark',  'activo' => ['cuentas_contables.index']],
        ],
    ],

    'lineas' => [
        'nombre' => 'Telefonía · Líneas',
        'menu' => ['lineas_telefonicas.*', 'roamings.*'],
        'tabs' => [
            ['ruta' => 'lineas_telefonicas.index', 'texto' => 'Líneas',   'icono' => 'bi-telephone-fill',  'activo' => ['lineas_telefonicas.index']],
            ['ruta' => 'roamings.index',           'texto' => 'Roamings', 'icono' => 'bi-globe-americas',  'activo' => ['roamings.index']],
        ],
    ],

    'importaciones' => [
        'nombre' => 'Telefonía · Importaciones',
        'menu' => ['importaciones_entel.*', 'importaciones_movistar.*', 'importaciones_wom.*'],
        'tabs' => [
            ['ruta' => 'importaciones_entel.index',    'texto' => 'Entel',    'icono' => 'bi-cloud-upload', 'activo' => ['importaciones_entel.index']],
            ['ruta' => 'importaciones_movistar.index', 'texto' => 'Movistar', 'icono' => 'bi-cloud-upload', 'activo' => ['importaciones_movistar.index']],
            ['ruta' => 'importaciones_wom.index',      'texto' => 'WOM',      'icono' => 'bi-cloud-upload', 'activo' => ['importaciones_wom.index']],
        ],
    ],

    'actas_telefonia' => [
        'nombre' => 'Telefonía · Actas de celulares',
        'menu' => ['actas_entrega_telefono.*', 'actas_devolucion_telefono.*'],
        'tabs' => [
            ['ruta' => 'actas_entrega_telefono.index',    'texto' => 'Entrega',    'icono' => 'bi-file-earmark-text-fill', 'activo' => ['actas_entrega_telefono.index']],
            ['ruta' => 'actas_devolucion_telefono.index', 'texto' => 'Devolución', 'icono' => 'bi-box-arrow-in-left',      'activo' => ['actas_devolucion_telefono.index']],
        ],
    ],

    'catalogos_telefonia' => [
        'nombre' => 'Telefonía · Catálogos',
        'menu' => ['emisores.*', 'ubicaciones.*', 'marcas.*', 'aparatos.*', 'centros_costo.*'],
        'tabs' => [
            ['ruta' => 'emisores.index',      'texto' => 'Emisores',         'icono' => 'bi-broadcast',      'activo' => ['emisores.index']],
            ['ruta' => 'ubicaciones.index',   'texto' => 'Ubicaciones',      'icono' => 'bi-geo-alt-fill',   'activo' => ['ubicaciones.index']],
            ['ruta' => 'marcas.index',        'texto' => 'Marcas',           'icono' => 'bi-tag-fill',       'activo' => ['marcas.index']],
            ['ruta' => 'aparatos.index',      'texto' => 'Modelos',          'icono' => 'bi-phone',          'activo' => ['aparatos.index']],
            ['ruta' => 'centros_costo.index', 'texto' => 'Centros de costo', 'icono' => 'bi-diagram-2-fill', 'activo' => ['centros_costo.index']],
        ],
    ],

    'sitios' => [
        'nombre' => 'Red y monitoreo · Sitios',
        'menu' => ['admin.sitios.index', 'admin.sitios.show', 'admin.sitios.resumen', 'admin.sitios.create', 'admin.sitios.edit',
                   'admin.sitios.dashboard', 'admin.sitios.descubrimiento', 'admin.sitios.enlaces', 'admin.sitios.importar'],
        'tabs' => [
            ['ruta' => 'admin.sitios.index',          'texto' => 'Fichas',              'icono' => 'bi-pin-map-fill', 'activo' => ['admin.sitios.index'],          'gate' => 'acceso_sitios'],
            ['ruta' => 'admin.sitios.dashboard',      'texto' => 'Avance',              'icono' => 'bi-graph-up',     'activo' => ['admin.sitios.dashboard'],      'gate' => 'acceso_sitios'],
            ['ruta' => 'admin.sitios.descubrimiento', 'texto' => 'Descubrir hosts',     'icono' => 'bi-search',       'activo' => ['admin.sitios.descubrimiento'], 'gate' => 'acceso_sitios'],
            ['ruta' => 'admin.sitios.enlaces',        'texto' => 'Enlaces con CheckMK', 'icono' => 'bi-link-45deg',   'activo' => ['admin.sitios.enlaces'],        'gate' => 'acceso_sitios'],
        ],
    ],

    'enlaces' => [
        'nombre' => 'Red y monitoreo · Incidencias de enlaces',
        'menu' => ['enlaces.*'],
        'tabs' => [
            ['ruta' => 'enlaces.incidencias.index', 'texto' => 'Incidencias', 'icono' => 'bi-exclamation-triangle', 'activo' => ['enlaces.incidencias.*'], 'gate' => 'acceso_enlaces'],
            ['ruta' => 'enlaces.servicios.index',   'texto' => 'Servicios',   'icono' => 'bi-hdd-network',          'activo' => ['enlaces.servicios.*'],   'gate' => 'acceso_enlaces'],
        ],
    ],

    'dhcp' => [
        'nombre' => 'Red y monitoreo · DHCP',
        'menu' => ['dhcp.*'],
        'tabs' => [
            ['ruta' => 'dhcp.dashboard',     'texto' => 'Panel',         'icono' => 'bi-speedometer2', 'activo' => ['dhcp.dashboard']],
            ['ruta' => 'dhcp.reservas',      'texto' => 'Reservas',      'icono' => 'bi-list-ul',      'activo' => ['dhcp.reservas']],
            ['ruta' => 'dhcp.configuracion', 'texto' => 'Configuración', 'icono' => 'bi-gear',         'activo' => ['dhcp.configuracion']],
        ],
    ],

    // El inventario es uno solo (todos los GLPI); el dominio se filtra adentro.
    // «Asignación» y «Migración» tienen permiso propio (módulos aparte).
    'inventario_equipos' => [
        'nombre' => 'Inventario TI · Equipos',
        'menu' => ['inventario.todos.equipos*', 'inventario.todos.completitud', 'inventario.asignacion.*', 'inventario.migracion.*'],
        'tabs' => [
            ['ruta' => 'inventario.todos.equipos',   'texto' => 'Equipos',           'icono' => 'bi-display-fill',     'activo' => ['inventario.todos.equipos'],  'gate' => 'acceso_inventario'],
            ['ruta' => 'inventario.todos.completitud', 'texto' => 'Completitud',      'icono' => 'bi-clipboard2-check', 'activo' => ['inventario.todos.completitud'], 'gate' => 'acceso_inventario'],
            ['ruta' => 'inventario.asignacion.index', 'texto' => 'Asignación rápida', 'icono' => 'bi-person-plus-fill', 'activo' => ['inventario.asignacion.*'],  'gate' => 'acceso_inventario_asignacion'],
            ['ruta' => 'inventario.migracion.index', 'texto' => 'Migración GLPI',    'icono' => 'bi-box-arrow-right',  'activo' => ['inventario.migracion.*'],   'gate' => 'acceso_inventario_migracion'],
        ],
    ],

    // Un dominio por pestaña. Al unificar los AD queda una sola y la barra desaparece sola.
    'ad' => [
        'nombre' => 'Active Directory',
        'menu' => ['admin.ad.elegir', 'admin.active_directory.*', 'admin.active_directory2.*', 'admin.active_directory3.*', 'admin.active_directory4.*', 'admin.ad_consolidado.*'],
        'tabs' => [
            ['ruta' => 'admin.active_directory.index',  'texto' => 'Verfrut',               'icono' => 'bi-diagram-3', 'activo' => ['admin.active_directory.index'],  'gate' => 'acceso_ad'],
            ['ruta' => 'admin.active_directory2.index', 'texto' => 'Grupo Verfrut (Perú)', 'icono' => 'bi-diagram-3', 'activo' => ['admin.active_directory2.index'], 'gate' => 'acceso_ad2'],
            ['ruta' => 'admin.active_directory3.index', 'texto' => 'Unifrutti',             'icono' => 'bi-diagram-3', 'activo' => ['admin.active_directory3.index'], 'gate' => 'acceso_ad3'],
            ['ruta' => 'admin.active_directory4.index', 'texto' => 'Unistgont',             'icono' => 'bi-diagram-3', 'activo' => ['admin.active_directory4.index'], 'gate' => 'acceso_ad4'],
            ['ruta' => 'admin.ad_consolidado.index',    'texto' => 'Todos los dominios',    'icono' => 'bi-table',     'activo' => ['admin.ad_consolidado.index'],    'gate' => 'acceso_ad_consolidado'],
        ],
    ],

    'entra' => [
        'nombre' => 'Entra ID',
        'menu' => ['admin.entra_id.*', 'admin.buzones.*'],
        'tabs' => [
            ['ruta' => 'admin.entra_id.index',         'texto' => 'Usuarios',             'icono' => 'bi-microsoft',            'activo' => ['admin.entra_id.index'],                         'gate' => 'acceso_entra'],
            ['ruta' => 'admin.entra_id.dashboard',     'texto' => 'Salud de datos',       'icono' => 'bi-heart-pulse',          'activo' => ['admin.entra_id.dashboard'],                     'gate' => 'acceso_entra'],
            ['ruta' => 'admin.entra_id.mfa.dashboard', 'texto' => 'MFA',                  'icono' => 'bi-shield-lock',          'activo' => ['admin.entra_id.mfa.dashboard', 'admin.entra_id.mfa.index'], 'gate' => 'acceso_entra'],
            ['ruta' => 'admin.buzones.dashboard',      'texto' => 'Buzones',              'icono' => 'bi-envelope-exclamation', 'activo' => ['admin.buzones.dashboard', 'admin.buzones.index'], 'gate' => 'acceso_entra'],
            ['ruta' => 'admin.entra_id.inspector',     'texto' => 'Inspector de valores', 'icono' => 'bi-clipboard2-data',      'activo' => ['admin.entra_id.inspector'],                     'gate' => 'acceso_entra'],
        ],
    ],

    'usuarios' => [
        'nombre' => 'Admin · Usuarios',
        'menu' => ['admin.usuarios.*'],
        'tabs' => [
            ['ruta' => 'admin.usuarios.index',   'texto' => 'Usuarios',             'icono' => 'bi-people-fill', 'activo' => ['admin.usuarios.index', 'admin.usuarios.create', 'admin.usuarios.edit'], 'gate' => 'admin'],
            ['ruta' => 'admin.usuarios.modulos', 'texto' => 'Usuarios por módulo', 'icono' => 'bi-grid-3x3-gap', 'activo' => ['admin.usuarios.modulos'], 'gate' => 'admin'],
        ],
    ],

    'kpi' => [
        'nombre' => 'KPIs',
        'menu' => ['admin.kpi.*'],
        'tabs' => [
            ['ruta' => 'admin.kpi.disponibilidad.dashboard',   'texto' => 'Disponibilidad',    'icono' => 'bi-activity',               'activo' => ['admin.kpi.disponibilidad.dashboard'],   'gate' => 'acceso_kpi'],
            ['ruta' => 'admin.kpi.disponibilidad.servicios',   'texto' => 'Servicios críticos', 'icono' => 'bi-hdd-stack',             'activo' => ['admin.kpi.disponibilidad.servicios'],   'gate' => 'acceso_kpi'],
            ['ruta' => 'admin.kpi.disponibilidad.excepciones', 'texto' => 'Excepciones',       'icono' => 'bi-shield-check',           'activo' => ['admin.kpi.disponibilidad.excepciones'], 'gate' => 'acceso_kpi'],
            // El informe anual es un documento suelto (sin layout): la pestaña lo abre, pero ahí no hay barra.
            ['ruta' => 'admin.kpi.disponibilidad.informe',     'texto' => 'Informe anual',     'icono' => 'bi-file-earmark-bar-graph', 'activo' => ['admin.kpi.disponibilidad.informe'],     'gate' => 'acceso_kpi'],
        ],
    ],

];
