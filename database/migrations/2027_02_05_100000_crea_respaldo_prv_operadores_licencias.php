<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Respaldo de la licencia y la categoría de habilitación de cada operador (ADR 0054 enmendado, ADR 0101: toda
 * cuenta de campo es operador, sin categoría de habilitación ni licencia) antes de quitarlas de `prv_operadores`
 * en `2027_02_05_100100_retira_licencia_y_categoria_de_prv_operadores` (invariante 15: ya hay datos reales).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('prv_operadores', 'licencia_numero')) {
            return;
        }

        if (! Schema::hasTable('respaldo_prv_operadores_licencias')) {
            Schema::create('respaldo_prv_operadores_licencias', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('operador_id');
                $table->string('licencia_numero', 40)->nullable();
                $table->date('licencia_vence')->nullable();
                $table->string('categoria_habilitacion', 40)->nullable();
                $table->dateTime('respaldado_en');
                $table->index(['operador_id'], 'respaldo_prv_operadores_licencias_operador_id_index');
            });
        }

        // `DB::table()` no aplica el scope de soft delete de Eloquent: ya incluye las filas con `deleted_at`.
        DB::table('prv_operadores')->orderBy('id')
            ->where(function ($consulta) {
                $consulta->whereNotNull('licencia_numero')
                    ->orWhereNotNull('licencia_vence')
                    ->orWhereNotNull('categoria_habilitacion');
            })
            ->select(['id', 'licencia_numero', 'licencia_vence', 'categoria_habilitacion'])
            ->chunkById(500, function ($operadores) {
                $ahora = now();
                DB::table('respaldo_prv_operadores_licencias')->insert($operadores->map(fn (object $operador): array => [
                    'operador_id' => $operador->id,
                    'licencia_numero' => $operador->licencia_numero,
                    'licencia_vence' => $operador->licencia_vence,
                    'categoria_habilitacion' => $operador->categoria_habilitacion,
                    'respaldado_en' => $ahora,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('respaldo_prv_operadores_licencias');
    }
};
