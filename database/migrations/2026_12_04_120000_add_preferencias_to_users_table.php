<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preferencias de cada usuario que valen en cualquier equipo (JSON). Por ahora
 * solo el inicio: {"inicio": {"orden": [...], "ocultos": [...]}}.
 * Tema y densidad siguen por navegador (localStorage): se aplican antes del
 * primer pintado, cuando todavía no hay sesión que consultar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('preferencias')->nullable()->after('zona_horaria');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('preferencias');
        });
    }
};
