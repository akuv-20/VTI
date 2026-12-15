<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dos módulos nuevos de Inventario TI, con permiso propio:
 *   - Migración GLPI (provisorio): avance de glpi.verfrut.cl → Helpdesk.
 *   - Asignación rápida: usuarios de Entra ID a los equipos de Helpdesk
 *     (escribe en GLPI por la API con el token de cada uno).
 *
 * Se habilitan a quienes ya tienen el inventario de Verfrut.
 */
return new class extends Migration
{
    private const MODULOS = [
        'inventario_migracion' => [
            'label'          => 'Migración GLPI',
            'descripcion'    => 'Avance de la migración de equipos de glpi.verfrut.cl a Helpdesk: cuáles ya están, cuáles faltan y cuáles no se migran.',
            'route_prefixes' => ['inventario.migracion.'],
            'orden'          => 43,
        ],
        'inventario_asignacion' => [
            'label'          => 'Asignación rápida de equipos',
            'descripcion'    => 'Asignar usuarios de Entra ID a los equipos de Helpdesk, con sugerencias según el usuario que capturó el inventario. Exige token personal de GLPI.',
            'route_prefixes' => ['inventario.asignacion.'],
            'orden'          => 44,
        ],
    ];

    public function up(): void
    {
        $base = DB::table('modulos')->where('nombre', 'inventario_ti')->value('id');
        $usuarios = $base ? DB::table('modulo_user')->where('modulo_id', $base)->pluck('user_id') : collect();

        foreach (self::MODULOS as $nombre => $m) {
            DB::table('modulos')->updateOrInsert(['nombre' => $nombre], [
                'grupo'          => 'Inventario TI',
                'label'          => $m['label'],
                'descripcion'    => $m['descripcion'],
                'route_prefixes' => json_encode($m['route_prefixes']),
                'orden'          => $m['orden'],
                'activo'         => true,
                'updated_at'     => now(),
                'created_at'     => now(),
            ]);

            $id = DB::table('modulos')->where('nombre', $nombre)->value('id');
            foreach ($usuarios as $userId) {
                DB::table('modulo_user')->insertOrIgnore(['modulo_id' => $id, 'user_id' => $userId]);
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::MODULOS) as $nombre) {
            $id = DB::table('modulos')->where('nombre', $nombre)->value('id');
            if ($id) {
                DB::table('modulo_user')->where('modulo_id', $id)->delete();
                DB::table('modulos')->where('id', $id)->delete();
            }
        }
    }
};
