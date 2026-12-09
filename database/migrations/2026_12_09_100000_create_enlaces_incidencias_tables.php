<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Incidencias de enlaces: los reclamos que se le hacen al proveedor (Entel)
 * cuando un servicio falla. Reemplaza al Excel «Servicios Entel automatizado».
 *
 * - enlaces_servicios: cada servicio contratado (el mantenedor). El código de
 *   servicio NO es único: Santa Ines, Trama Telefónica y TRUNK IP comparten el
 *   mismo, así que la llave es el id y el nombre.
 * - enlaces_incidencias: un reclamo. Un mismo N° de ticket puede repetirse en
 *   varios servicios (una falla masiva se reporta con un solo ticket), por eso
 *   tampoco es único.
 * - enlaces_seguimientos: cada llamada o novedad sobre un ticket ya abierto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enlaces_servicios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120)->unique();
            $table->string('codigo_servicio', 40)->nullable()->index();
            $table->foreignId('compania_id')->nullable()->constrained('companias')->nullOnDelete();
            $table->string('tipo', 40)->nullable();
            $table->string('velocidad', 20)->nullable();
            $table->string('otc', 40)->nullable();
            $table->foreignId('sitio_id')->nullable()->constrained('sitios')->nullOnDelete();
            $table->string('host_checkmk', 120)->nullable();
            $table->boolean('activo')->default(true);
            $table->text('notas')->nullable();
            $table->timestamps();
        });

        Schema::create('enlaces_incidencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enlace_servicio_id')->constrained('enlaces_servicios')->restrictOnDelete();
            $table->string('numero_ticket', 40)->nullable()->index();
            // Nulo solo en el histórico más antiguo del Excel, que no tenía fecha.
            $table->dateTime('abierta_at')->nullable()->index();
            // El Excel trae fechas sin hora: se guardan a medianoche y se
            // muestran sin hora, y no entran en el cálculo de tiempos.
            $table->boolean('hora_desconocida')->default(false);
            $table->string('estado', 12)->default('abierta')->index();
            $table->string('categoria', 20)->nullable()->index();
            $table->string('motivo')->nullable();
            $table->foreignId('reportado_por_id')->nullable()->constrained('users')->nullOnDelete();
            // Quién reportó según el Excel (login), para los técnicos que ya no
            // están en el VTI.
            $table->string('reportado_por_texto', 60)->nullable();
            $table->string('tecnico_proveedor', 80)->nullable();
            $table->string('tecnico_terreno', 80)->nullable();
            $table->dateTime('cerrada_at')->nullable();
            $table->boolean('cierre_hora_desconocida')->default(false);
            $table->text('solucion')->nullable();
            $table->foreignId('cerrada_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('referencia_anterior', 120)->nullable();
            $table->string('origen', 10)->default('manual');
            $table->unsignedInteger('excel_fila')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['enlace_servicio_id', 'abierta_at']);
        });

        Schema::create('enlaces_seguimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enlace_incidencia_id')->constrained('enlaces_incidencias')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('autor_texto', 60)->nullable();
            $table->dateTime('fecha_at');
            $table->text('texto');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enlaces_seguimientos');
        Schema::dropIfExists('enlaces_incidencias');
        Schema::dropIfExists('enlaces_servicios');
    }
};
