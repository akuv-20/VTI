<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Agente 2: cuántas veces reabrió el navegador y por qué, y si la TV recibe imagen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pantallas', function (Blueprint $t) {
            $t->unsignedSmallInteger('reaperturas')->nullable()->after('titulo');   // desde que encendió
            $t->string('reapertura_motivo', 120)->nullable()->after('reaperturas');
            $t->timestamp('reabierto_at')->nullable()->after('reapertura_motivo');
            $t->string('video', 20)->nullable()->after('reabierto_at');             // encendido | apagado | desconectado
        });
    }

    public function down(): void
    {
        Schema::table('pantallas', fn (Blueprint $t) => $t->dropColumn(['reaperturas', 'reapertura_motivo', 'reabierto_at', 'video']));
    }
};
