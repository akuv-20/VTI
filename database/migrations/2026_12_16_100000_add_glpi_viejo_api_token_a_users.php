<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token personal de la API de glpi.verfrut.cl (el GLPI en retiro).
 *
 * Provisorio: lo usa solo Migración GLPI para mandar a la papelera los
 * registros viejos de los equipos que ya están en Helpdesk. Se borra junto
 * con ese módulo. Va sin cifrar por lo mismo que `glpi_api_token`:
 * desarrollo y producción comparten la base pero no la APP_KEY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('glpi_viejo_api_token')->nullable()->after('glpi_api_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('glpi_viejo_api_token');
        });
    }
};
