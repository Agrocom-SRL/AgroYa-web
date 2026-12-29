<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `ind_posiciones`: la posición guardada del indicador de color (ADR 0111), para filtrar y ordenar sin calcular al vuelo.
 * Se rehace sola (evento y tarea diaria). `vetado_en` es el punto de entrada del veto: nada la escribe todavía.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ind_posiciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique('ind_posiciones_usuario_id_unique')->constrained('sec_usuarios')->cascadeOnDelete();
            $table->string('tipo', 10);
            $table->smallInteger('posicion');
            $table->string('nivel', 20);
            $table->dateTime('calculado_en');
            $table->dateTime('vetado_en')->nullable();
            // Para la línea «qué pasó» de la lista, sin recalcular: cantidad por clase de hecho.
            $table->boolean('suspendida')->default(false);
            $table->json('hechos')->nullable();
            $table->dateTime('ultima_actividad_en')->nullable();
            $table->datetimes();
            $table->index(['tipo', 'nivel'], 'ind_posiciones_tipo_nivel_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ind_posiciones');
    }
};
