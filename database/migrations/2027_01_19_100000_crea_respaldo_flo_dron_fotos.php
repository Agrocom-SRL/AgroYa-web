<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Respaldo del tipo de cada foto de dron (ADR 0091) antes de quitarlo de `flo_dron_fotos` en
 * `2027_01_19_100100_retira_tipo_de_flo_dron_fotos` (invariante 15: ya hay datos reales).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('respaldo_flo_dron_fotos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('foto_id');
            $table->string('tipo', 16)->nullable();
            $table->dateTime('respaldado_en');
            $table->index(['foto_id'], 'respaldo_flo_dron_fotos_foto_id_index');
        });

        $ahora = now();
        DB::table('flo_dron_fotos')->orderBy('id')->select(['id', 'tipo'])
            ->chunk(500, function ($fotos) use ($ahora) {
                DB::table('respaldo_flo_dron_fotos')->insert($fotos->map(fn (object $foto): array => [
                    'foto_id' => $foto->id,
                    'tipo' => $foto->tipo,
                    'respaldado_en' => $ahora,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('respaldo_flo_dron_fotos');
    }
};
