<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipos cargados a Helpdesk desde VTI, sin esperar al agente (CargaHelpdesk).
 * Provisorio, igual que la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('migracion_glpi_equipos', function (Blueprint $t) {
            $t->boolean('helpdesk_sin_agente')->default(false);   // su ficha de Helpdesk no la mantiene un agente
            $t->unsignedInteger('cargado_id')->nullable()->index(); // ficha que creó VTI en Helpdesk
            $t->timestamp('cargado_at')->nullable();
            $t->string('cargado_por')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('migracion_glpi_equipos', function (Blueprint $t) {
            $t->dropColumn(['helpdesk_sin_agente', 'cargado_id', 'cargado_at', 'cargado_por']);
        });
    }
};
