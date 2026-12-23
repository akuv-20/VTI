<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pantallas: equipos con Ubuntu que encienden solos y muestran una web. Cada
 * uno consulta a VTI qué mostrar e informa cómo está (sin SSH).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pantallas', function (Blueprint $t) {
            $t->id();
            $t->string('nombre', 120)->unique();
            $t->string('lugar', 160)->nullable();
            $t->string('host_checkmk', 120)->nullable();
            $t->string('destino', 20)->default('url');   // muro | asistencia | mapas | url
            $t->text('url')->nullable();                 // solo con destino = url

            // Alta: código de un uso → clave propia. De ambos se guarda solo el hash.
            $t->char('codigo_hash', 64)->nullable()->unique();
            $t->timestamp('codigo_vence_at')->nullable();
            $t->char('token_hash', 64)->nullable()->unique();
            $t->timestamp('instalada_at')->nullable();

            // Lo último que informó el equipo.
            $t->timestamp('visto_at')->nullable();
            $t->timestamp('encendido_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('equipo', 120)->nullable();
            $t->string('sistema', 120)->nullable();
            $t->string('version_agente', 20)->nullable();
            $t->boolean('navegador')->default(false);    // ¿está abierto?
            $t->boolean('aplicada')->default(false);     // ¿ya abrió la web vigente?
            $t->boolean('desviada')->default(false);     // ¿terminó en otra página (p. ej. un login)?
            $t->unsignedSmallInteger('web_codigo')->nullable(); // HTTP; 0 = no conectó
            $t->unsignedSmallInteger('web_error')->nullable();  // código de salida de curl
            $t->string('url_mostrada', 500)->nullable();
            $t->string('titulo', 200)->nullable();
            $t->timestamps();
        });

        DB::table('modulos')->updateOrInsert(['nombre' => 'pantallas'], [
            'grupo'          => 'Monitoreo',
            'label'          => 'Pantallas',
            'descripcion'    => 'Equipos que muestran una web a pantalla completa: qué muestra cada uno, cambiarlo a distancia y ver si está funcionando.',
            'route_prefixes' => json_encode(['pantallas.']),
            'orden'          => 58,
            'activo'         => true,
            'updated_at'     => now(),
            'created_at'     => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('modulos')->where('nombre', 'pantallas')->value('id');
        if ($id) {
            DB::table('modulo_user')->where('modulo_id', $id)->delete();
            DB::table('modulos')->where('id', $id)->delete();
        }
        Schema::dropIfExists('pantallas');
    }
};
