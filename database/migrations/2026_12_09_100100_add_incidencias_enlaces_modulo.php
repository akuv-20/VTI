<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('modulos')->updateOrInsert(
            ['nombre' => 'incidencias_enlaces'],
            [
                'grupo'          => 'Monitoreo',
                'label'          => 'Incidencias de enlaces',
                'descripcion'    => 'Reclamos al proveedor (Entel) por fallas en los enlaces: registro, seguimiento y cierre, más el mantenedor de servicios contratados.',
                'route_prefixes' => json_encode(['enlaces.']),
                'orden'          => 57,
                'activo'         => true,
                'updated_at'     => now(),
                'created_at'     => now(),
            ]
        );
    }

    public function down(): void
    {
        $modulo = DB::table('modulos')->where('nombre', 'incidencias_enlaces')->first();
        if ($modulo) {
            DB::table('modulo_user')->where('modulo_id', $modulo->id)->delete();
            DB::table('modulos')->where('id', $modulo->id)->delete();
        }
    }
};
