<?php

/*
|--------------------------------------------------------------------------
| Inventario TI: GLPI de donde salen los equipos y dominios a los que pertenecen
|--------------------------------------------------------------------------
|
| Son dos cosas distintas y no hay que mezclarlas:
|
|   glpis    → de DÓNDE sale el dato. Hoy hay dos porque los equipos de
|              glpi.verfrut.cl se están migrando a helpdesk.unifrutti.com.
|              Cuando la migración termine se borra la entrada `verfrut` y
|              todo sigue funcionando con un solo GLPI.
|
|   dominios → a qué Active Directory PERTENECE el equipo (verfrut.cl,
|              unifrutti.com). Sale del dominio que informa el agente, no del
|              GLPI en que esté, así que un equipo no cambia de dominio al
|              migrarse. De acá salen el AD, el antivirus y el permiso.
|
| El inventario es uno solo (App\Services\InventarioUnificado): junta los
| GLPI, saca los duplicados (gana el principal) y se filtra por dominio.
|
| Las CLAVES de los GLPI coinciden con las de los dominios a propósito: las
| actas y las URL de las fichas guardan esa clave (`verfrut`, `unifrutti`)
| desde antes de esta separación, y así siguen siendo válidas sin migrar
| datos. En una ficha la clave es la del GLPI; en un filtro, la del dominio.
|
| Las CREDENCIALES no están aquí: las conexiones (`glpi`, `glpi_unifrutti`,
| `default`, `tertiary`) se configuran en Admin → Configuración y se aplican
| en AppServiceProvider::boot().
|
*/

return [

    'glpis' => [

        // El primero es el principal: si un equipo está en los dos, gana este.
        'unifrutti' => [
            'label'        => 'Helpdesk',
            'host'         => 'helpdesk.unifrutti.com',
            'conexion'     => 'glpi_unifrutti',
            'url'          => null,          // null = la de la API (Admin → Configuración)
            'excluir_user' => null,
        ],

        'verfrut' => [
            'label'        => 'GLPI Verfrut',
            'host'         => 'glpi.verfrut.cl',
            'conexion'     => 'glpi',
            'url'          => 'https://glpi.verfrut.cl',

            // Usuario de GLPI que no cuenta como equipo asignado («etiquetas»).
            // Es un id de ESTA base: en la otra el mismo número es otra persona.
            'excluir_user' => 138,

            // Se está migrando al principal: sus equipos que ya llegaron allá
            // se esconden del inventario y los que faltan llevan «por migrar».
            'en_retiro'    => true,
        ],

    ],

    'dominios' => [

        'verfrut' => [
            'label'     => 'Verfrut',
            'dominio'   => 'verfrut.cl',
            'ad'        => null,          // null = conexión LDAP por defecto
            'gate'      => 'acceso_inventario_verfrut',
            'color'     => '#2563eb',
            'icono'     => 'bi-building',

            // Antivirus corporativo. Se busca por coincidencia parcial sobre el
            // nombre que reporta el agente («Endpoint Security», «…Tools»…).
            // Puede ser una lista: Verfrut migra de Bitdefender a ESET, y
            // mientras convivan cualquiera de los dos cuenta como protegido.
            'antivirus' => ['Bitdefender', 'ESET'],
        ],

        'unifrutti' => [
            'label'     => 'Unifrutti',
            'dominio'   => 'unifrutti.com',
            'ad'        => 'tertiary',
            'gate'      => 'acceso_inventario_unifrutti',
            'color'     => '#0078d4',
            'icono'     => 'bi-globe-americas',
            'antivirus' => 'ESET',
        ],

    ],

];
