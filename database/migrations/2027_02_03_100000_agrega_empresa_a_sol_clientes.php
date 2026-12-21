<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empresa de referencia opcional en `sol_clientes` (ADR 0096, punto 3; F8): dato informal que la
 * persona declara al registrarse o en «Mis datos», distinto de `razon_social` (que es su propio
 * nombre o razón social como cliente). No es obligatoria, no se exige registrar una organización
 * formal y no se fusionan duplicados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_clientes', function (Blueprint $table): void {
            $table->string('empresa', 150)->nullable()->after('razon_social');
        });
    }

    public function down(): void
    {
        Schema::table('sol_clientes', function (Blueprint $table): void {
            $table->dropColumn('empresa');
        });
    }
};
