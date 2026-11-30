<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que el cliente ya pide al publicar, como campos propios en vez de líneas
 * de `observaciones`: `tipo_insumo` (líquido o sólido, HU-79), `productos`
 * (códigos del catálogo por tipo de insumo; `producto_indicado` sigue como
 * texto libre), `numero_aplicaciones` (1 a 3), la urgencia declarada por el
 * cliente (`fecha_limite` y `motivo_urgencia`, `negociacion-contrato.md`
 * §3.10) y la `limpieza` y la `distancia_hacienda_km` del terreno, congeladas
 * en la solicitud como su ubicación. Aditiva: todas nulas, sin tocar filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->string('tipo_insumo', 10)->nullable();
            $table->jsonb('productos')->nullable();
            $table->unsignedSmallInteger('numero_aplicaciones')->nullable();
            $table->date('fecha_limite')->nullable();
            $table->string('motivo_urgencia', 20)->nullable();
            $table->string('limpieza', 20)->nullable();
            $table->decimal('distancia_hacienda_km', 8, 2)->nullable();
        });

        // Solo pgsql: SQLite no soporta ADD CONSTRAINT (tests/Unit no migran).
        if (DB::getDriverName() === 'pgsql') {
            $prefijo = DB::getTablePrefix();
            $tabla = "{$prefijo}sol_solicitudes_servicio";

            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_tipo_insumo_chk CHECK (tipo_insumo IS NULL OR tipo_insumo IN ('liquido', 'solido'))");
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_numero_aplicaciones_chk CHECK (numero_aplicaciones IS NULL OR numero_aplicaciones >= 1)");
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_motivo_urgencia_chk CHECK (motivo_urgencia IS NULL OR motivo_urgencia IN ('plaga', 'siembra', 'cosecha', 'clima', 'otro'))");
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_limpieza_chk CHECK (limpieza IS NULL OR limpieza IN ('limpio', 'algunos_obstaculos', 'muchos_obstaculos'))");
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_distancia_hacienda_chk CHECK (distancia_hacienda_km IS NULL OR distancia_hacienda_km >= 0)");
            // Sin urgencia declarada no hay fecha límite ni motivo (§3.10). Las urgentes ya
            // guardadas sin fecha límite siguen válidas: la fecha se exige al crear o cambiar.
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$tabla}_urgencia_chk CHECK (urgente OR (fecha_limite IS NULL AND motivo_urgencia IS NULL))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $prefijo = DB::getTablePrefix();
            $tabla = "{$prefijo}sol_solicitudes_servicio";

            foreach (['urgencia', 'distancia_hacienda', 'limpieza', 'motivo_urgencia', 'numero_aplicaciones', 'tipo_insumo'] as $nombre) {
                DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT IF EXISTS {$tabla}_{$nombre}_chk");
            }
        }

        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->dropColumn(['tipo_insumo', 'productos', 'numero_aplicaciones', 'fecha_limite', 'motivo_urgencia', 'limpieza', 'distancia_hacienda_km']);
        });
    }
};
