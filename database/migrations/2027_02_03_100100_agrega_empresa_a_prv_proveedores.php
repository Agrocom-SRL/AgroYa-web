<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empresa de referencia opcional en `prv_proveedores` (ADR 0096, punto 3; F8): «Empresa (opcional)»
 * que declara el titular independiente al registrarse o en «Mis datos», distinto de `razon_social`
 * (que es su propio nombre o el de la empresa formal del tipo `tercero`). No es obligatoria, no se
 * exige registrar una organización formal y no se fusionan duplicados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prv_proveedores', function (Blueprint $table): void {
            $table->string('empresa', 150)->nullable()->after('razon_social');
        });
    }

    public function down(): void
    {
        Schema::table('prv_proveedores', function (Blueprint $table): void {
            $table->dropColumn('empresa');
        });
    }
};
