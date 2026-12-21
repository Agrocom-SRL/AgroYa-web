<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_preferencias` — módulo NEG. Estado vigente de la tabla (ADR 0024). Los booleanos de categoría (`ofertas`, `mensajes`,
 * `avance`, `calificaciones`) se retiraron reconsolidando el esquema (ADR 0099 §C, invariante 15 en beta): las categorías de
 * aviso viven en `ntf_preferencias_avisos`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_preferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->cascadeOnDelete();
            $table->boolean('nuevas_solicitudes')->default(true);
            $table->decimal('hectareas_minimas', 12, 4)->nullable();
            $table->json('filtros')->nullable();
            $table->datetimes();
            $table->unique(['usuario_id'], 'neg_preferencias_usuario_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_preferencias');
    }
};
