<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Se elimina la fecha de nacimiento de `sec_personas` y `prv_proveedores` (ADR 0075): la mayoría de edad se acredita con
 * la casilla «Soy mayor de 18 años» (`sec_usuarios.mayoria_declarada_en`). Es un dato personal que la empresa no necesita,
 * así que se borra y no pasa a `respaldo_*` (excepción permanente del invariante 15, ADR 0047). `down()` recrea la columna
 * vacía: el valor no se recupera.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_personas', function (Blueprint $table) {
            $table->dropColumn('fecha_nacimiento');
        });

        Schema::table('prv_proveedores', function (Blueprint $table) {
            $table->dropColumn('fecha_nacimiento');
        });
    }

    public function down(): void
    {
        Schema::table('sec_personas', function (Blueprint $table) {
            $table->date('fecha_nacimiento')->nullable()->after('apellidos');
        });

        Schema::table('prv_proveedores', function (Blueprint $table) {
            $table->date('fecha_nacimiento')->nullable()->after('documento_identidad');
        });
    }
};
