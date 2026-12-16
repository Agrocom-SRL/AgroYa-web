<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_usuarios.contrasena_cambiada_en` (ADR 0083): cuándo la cuenta del panel eligió su propia contraseña. NULL obliga a
 * cambiarla en el primer ingreso al panel web antes de abrir cualquier otra página (`ExigirCambioDeContrasena`). Así toda
 * cuenta sembrada o creada por un administrador queda obligada sin tocar los seeders. Las cuentas de app (comparten la
 * tabla) no la usan: el middleware solo corre en las rutas del panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->timestamp('contrasena_cambiada_en')->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->dropColumn('contrasena_cambiada_en');
        });
    }
};
