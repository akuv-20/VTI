<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Se retira el mapa geográfico de los sitios: no se usaba. Se van el módulo,
 * sus permisos y las vistas guardadas que apuntaran a esa pantalla.
 */
return new class extends Migration
{
    public function up(): void
    {
        $modulo = DB::table('modulos')->where('nombre', 'mapa_geografico')->first();
        if ($modulo) {
            DB::table('modulo_user')->where('modulo_id', $modulo->id)->delete();
            DB::table('modulos')->where('id', $modulo->id)->delete();
        }
        DB::table('vistas_guardadas')->where('ruta', 'like', 'admin.mapa-geografico%')->delete();
    }

    public function down(): void
    {
        // Vuelve el registro del módulo (sin los permisos que tenía).
        DB::table('modulos')->updateOrInsert(
            ['nombre' => 'mapa_geografico'],
            [
                'grupo'          => 'Monitoreo',
                'label'          => 'Mapa geográfico',
                'descripcion'    => 'Ubicación real de los sitios sobre el mapa, agrupados por cercanía y coloreados por estado del enlace',
                'route_prefixes' => json_encode(['admin.mapa-geografico']),
                'orden'          => 57,
                'activo'         => true,
                'updated_at'     => now(),
                'created_at'     => now(),
            ]
        );
    }
};
