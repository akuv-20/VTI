<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vínculo de cada persona con sus cuentas, para la ficha 360°.
 *
 * Hasta ahora una persona era solo un nombre, y con un nombre no se cruza
 * nada de forma confiable (tildes, segundos apellidos, homónimos). El correo
 * es la llave común: con él se encuentra la cuenta de Entra ID y el usuario
 * de GLPI. La cuenta de AD se guarda aparte —sAMAccountName y la conexión
 * LdapRecord— porque hay cuentas sin correo y porque son cuatro dominios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios_telefonicos', function (Blueprint $table) {
            $table->string('correo', 190)->nullable()->after('nombre')->index();
            $table->string('ad_sam', 100)->nullable()->after('correo');
            $table->string('ad_conexion', 20)->nullable()->after('ad_sam');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios_telefonicos', function (Blueprint $table) {
            $table->dropIndex(['correo']);
            $table->dropColumn(['correo', 'ad_sam', 'ad_conexion']);
        });
    }
};
