<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento de la migración de equipos de glpi.verfrut.cl a Helpdesk.
 *
 * Una fila por equipo del GLPI viejo, congelada la primera vez que se ve: así
 * el total no baja a medida que se migra y se borran los registros viejos.
 * Módulo provisorio: al terminar la migración se borra junto con la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migracion_glpi_equipos', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('origen_id')->unique();        // id en el GLPI viejo
            $t->string('nombre');
            $t->string('serial')->nullable();
            $t->string('serial_clave')->default('')->index();  // serial normalizado (vacío si es de relleno)
            $t->string('uuid')->nullable();
            $t->string('contact')->nullable();
            $t->string('usuario_origen')->nullable();          // usuario asignado en el GLPI viejo
            $t->string('dominio_nombre')->nullable();
            $t->string('so')->nullable();
            $t->string('ubicacion')->nullable();
            $t->boolean('excluido_auto')->default(false);      // etiquetado: no se migra salvo que se diga
            $t->string('decision', 20)->nullable();            // null | no_migrar | migrar
            $t->string('decision_motivo', 300)->nullable();
            $t->string('decision_por')->nullable();
            $t->timestamp('decision_at')->nullable();
            $t->timestamp('ultimo_reporte_origen')->nullable(); // último contacto del agente en el viejo
            $t->unsignedInteger('helpdesk_id')->nullable();
            $t->unsignedInteger('helpdesk_users_id')->nullable();
            $t->timestamp('migrado_at')->nullable();           // alta en Helpdesk (date_creation)
            $t->timestamp('origen_eliminado_at')->nullable();  // dejó de estar vivo en el viejo
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migracion_glpi_equipos');
    }
};
