<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `username` y `password` de `sec_usuarios` pasan a admitir NULL (ADR 0082): las cuentas de app (`cliente` y `proveedor`)
 * se registran con el celular verificado y no llevan usuario ni contraseña. Las cuentas de `panel` (ADR 0004) siguen
 * exigiéndolos, pero esa obligación la dan sus casos de uso y formularios, no la base (comparten la tabla).
 *
 * El índice único `sec_usuarios_username_activo_unique` no cambia: `username_activo` vale NULL cuando `username` es NULL
 * y varios NULL no chocan en un UNIQUE. `down()` no puede volver a NOT NULL si ya hay cuentas sin usuario o sin contraseña.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->change();
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
