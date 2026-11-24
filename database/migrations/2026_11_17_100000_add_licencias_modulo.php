<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('modulos')->updateOrInsert(
            ['nombre' => 'licencias'],
            [
                'grupo'          => 'Inventario TI',
                'label'          => 'Licencias',
                'descripcion'    => 'Registro de licencias compradas (cantidad, plazo, proveedor y documentos), guardadas en el GLPI de Unifrutti. Registrar exige token personal de GLPI y un perfil que pueda editar licencias.',
                'route_prefixes' => json_encode(['licencias.']),
                'orden'          => 42,
                'activo'         => true,
                'updated_at'     => now(),
                'created_at'     => now(),
            ]
        );
    }

    public function down(): void
    {
        $modulo = DB::table('modulos')->where('nombre', 'licencias')->first();
        if ($modulo) {
            DB::table('modulo_user')->where('modulo_id', $modulo->id)->delete();
            DB::table('modulos')->where('id', $modulo->id)->delete();
        }
    }
};
