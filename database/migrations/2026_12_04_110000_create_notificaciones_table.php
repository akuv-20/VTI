<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificaciones de la campana: una fila por destinatario. `clave` identifica
 * el evento (p. ej. «host:AP_BODEGA:caida:1733300000») y, con el usuario, es
 * única: el mismo evento nunca llega dos veces a la misma persona.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 40);
            $table->string('titulo', 200);
            $table->string('detalle', 300)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('icono', 40)->default('bi-bell');
            $table->string('tono', 10)->default('info');
            $table->string('clave', 150);
            $table->timestamp('leida_en')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'clave']);
            $table->index(['user_id', 'leida_en', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};
