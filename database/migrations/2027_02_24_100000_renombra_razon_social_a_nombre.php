<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Clientes y operadores son solo personas (ADR 0115): `razon_social` pasa a `nombre`. Solo cambia la columna; reentrante. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'razon_social')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('razon_social', 'nombre'));
            }
        }
    }

    public function down(): void
    {
        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'nombre')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('nombre', 'razon_social'));
            }
        }
    }
};
