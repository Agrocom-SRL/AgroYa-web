<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El dron del marketplace deja de tener número de serie, año y ancho de pasada (ADR 0090): nadie los pide ni los
 * muestra. Sus valores ya quedaron en `respaldo_flo_drones` (migración anterior, invariante 15). Se quitan primero el
 * único de la serie y su columna generada, y en MariaDB el CHECK del ancho.
 * `down()` devuelve las tres columnas como nullable, con los valores del respaldo, y vuelve a crear el único.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ya aplicada (las pruebas pueden levantar el esquema dos veces): nada que quitar.
        if (! Schema::hasColumn('flo_drones', 'numero_serie')) {
            return;
        }

        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}flo_drones` DROP CONSTRAINT `{$p}flo_drones_ancho_pasada_m_check`");
        }

        Schema::table('flo_drones', function (Blueprint $table) {
            $table->dropUnique('flo_drones_numero_serie_activo_unique');
        });

        Schema::table('flo_drones', function (Blueprint $table) {
            $table->dropColumn('numero_serie_activo');
        });

        Schema::table('flo_drones', function (Blueprint $table) {
            $table->dropColumn(['numero_serie', 'anio', 'ancho_pasada_m']);
        });
    }

    public function down(): void
    {
        Schema::table('flo_drones', function (Blueprint $table) {
            $table->string('numero_serie', 60)->nullable()->after('modelo');
            $table->decimal('ancho_pasada_m', 5, 2)->nullable()->after('capacidad_tanque_l');
            $table->smallInteger('anio')->nullable()->after('aprobado_en');
        });

        DB::table('respaldo_flo_drones')->orderBy('id')->each(function (object $fila) {
            DB::table('flo_drones')->where('id', $fila->dron_id)->update([
                'numero_serie' => $fila->numero_serie,
                'anio' => $fila->anio,
                'ancho_pasada_m' => $fila->ancho_pasada_m,
            ]);
        });

        Schema::table('flo_drones', function (Blueprint $table) {
            $table->string('numero_serie_activo', 60)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `numero_serie` END')->invisible();
            $table->unique(['numero_serie_activo'], 'flo_drones_numero_serie_activo_unique');
        });

        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}flo_drones` ADD CONSTRAINT `{$p}flo_drones_ancho_pasada_m_check` CHECK ((ancho_pasada_m > 0))");
        }
    }
};
