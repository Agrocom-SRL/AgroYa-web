<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aprobación del operador por la oficina sin todos sus documentos (ADR 0062, que amplía el 0046 punto 19): `prv_operadores`
 * marca al operador cuya identidad comprobó la oficina en persona, con su autor y su motivo, igual que `sol_clientes`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prv_operadores', function (Blueprint $table) {
            $table->dateTime('verificada_por_oficina_en')->nullable();
            $table->unsignedBigInteger('verificada_por_oficina_por')->nullable();
            $table->string('verificada_por_oficina_motivo', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prv_operadores', function (Blueprint $table) {
            $table->dropColumn(['verificada_por_oficina_en', 'verificada_por_oficina_por', 'verificada_por_oficina_motivo']);
        });
    }
};
