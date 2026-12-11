<?php

use App\Dominios\Compartido\Dominio\CentroideDeGeometria;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada terreno guarda `latitud` y `longitud` (centroide de su `geometria`, ver `CentroideDeGeometria`) en columnas
 * indexadas, para filtrar por área del mapa en SQL sin leer el JSON.
 *
 * - Aditiva y reversible: dos `DECIMAL(10,7)` nulos y un índice compuesto; no borra datos.
 * - Rellena los terrenos existentes (también los dados de baja) por lotes; repetirla es inocua.
 * - Desde aquí las mantiene el modelo `Terreno` al guardar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sol_terrenos', 'latitud')) {
            Schema::table('sol_terrenos', function (Blueprint $table) {
                $table->decimal('latitud', 10, 7)->nullable()->after('geometria');
                $table->decimal('longitud', 10, 7)->nullable()->after('latitud');
                $table->index(['latitud', 'longitud'], 'sol_terrenos_latitud_longitud_index');
            });
        }

        DB::table('sol_terrenos')->whereNotNull('geometria')->orderBy('id')->chunkById(500, function ($terrenos): void {
            foreach ($terrenos as $terreno) {
                $geometria = json_decode((string) $terreno->geometria, true);
                $centro = is_array($geometria) ? CentroideDeGeometria::de($geometria) : null;

                if ($centro === null) {
                    continue;
                }

                DB::table('sol_terrenos')->where('id', $terreno->id)->update([
                    'latitud' => number_format($centro['latitud'], 7, '.', ''),
                    'longitud' => number_format($centro['longitud'], 7, '.', ''),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('sol_terrenos', function (Blueprint $table) {
            $table->dropIndex('sol_terrenos_latitud_longitud_index');
            $table->dropColumn(['latitud', 'longitud']);
        });
    }
};
