<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vistas guardadas de las tablas vivas: un nombre para una combinación de
 * filtros («líneas Entel sin usuario») que cada usuario deja a un clic.
 * `ruta` es el nombre de la ruta del listado; `consulta`, su query string.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vistas_guardadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ruta', 120);
            $table->string('nombre', 60);
            $table->string('consulta', 1000);
            $table->timestamps();
            $table->index(['user_id', 'ruta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vistas_guardadas');
    }
};
