<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuenta «en espera» (ADR 0066) en `prv_proveedores`: marca manual de un administrador, no un bloqueo. Guarda desde cuándo, quién y por qué (el titular también opera en el mercado).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prv_proveedores', function (Blueprint $table): void {
            $table->dateTime('en_espera_desde')->nullable();
            $table->unsignedBigInteger('en_espera_por')->nullable();
            $table->string('en_espera_motivo', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prv_proveedores', function (Blueprint $table): void {
            $table->dropColumn(['en_espera_desde', 'en_espera_por', 'en_espera_motivo']);
        });
    }
};
