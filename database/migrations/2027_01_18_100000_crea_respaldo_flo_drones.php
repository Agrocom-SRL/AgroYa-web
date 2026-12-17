<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Respaldo del número de serie, el año y el ancho de pasada de cada dron (ADR 0090) antes de quitarlos de
 * `flo_drones` en `2027_01_18_100100_retira_serie_anio_y_ancho_de_flo_drones` (invariante 15: ya hay datos reales).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('respaldo_flo_drones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('dron_id');
            $table->string('numero_serie', 60)->nullable();
            $table->smallInteger('anio')->nullable();
            $table->decimal('ancho_pasada_m', 5, 2)->nullable();
            $table->dateTime('respaldado_en');
            $table->index(['dron_id'], 'respaldo_flo_drones_dron_id_index');
        });

        $ahora = now();
        DB::table('flo_drones')->orderBy('id')->select(['id', 'numero_serie', 'anio', 'ancho_pasada_m'])
            ->chunk(500, function ($drones) use ($ahora) {
                DB::table('respaldo_flo_drones')->insert($drones->map(fn (object $dron): array => [
                    'dron_id' => $dron->id,
                    'numero_serie' => $dron->numero_serie,
                    'anio' => $dron->anio,
                    'ancho_pasada_m' => $dron->ancho_pasada_m,
                    'respaldado_en' => $ahora,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('respaldo_flo_drones');
    }
};
