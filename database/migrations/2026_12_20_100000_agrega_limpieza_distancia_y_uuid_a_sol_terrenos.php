<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La propiedad del cliente con lo que la app ya pide al registrarla:
 * `limpieza` del terreno (catálogo de HU-73), `distancia_hacienda_km` (decimal
 * exacto, invariante 6) y `uuid_cliente`, que hace idempotente
 * `POST /api/terrenos` (invariante 1). Aditiva: las tres son nulas y los
 * terrenos ya registrados siguen igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_terrenos', function (Blueprint $table) {
            $table->string('limpieza', 20)->nullable();
            $table->decimal('distancia_hacienda_km', 8, 2)->nullable();
            $table->uuid('uuid_cliente')->nullable();
            // Un reintento con el mismo uuid nunca crea otro terreno; los NULL no chocan entre sí.
            $table->unique('uuid_cliente', 'sol_terrenos_uuid_cliente_unique');
        });

        // Solo pgsql: SQLite no soporta ADD CONSTRAINT (tests/Unit no migran).
        if (DB::getDriverName() === 'pgsql') {
            $prefijo = DB::getTablePrefix();

            DB::statement("ALTER TABLE {$prefijo}sol_terrenos ADD CONSTRAINT {$prefijo}sol_terrenos_limpieza_chk CHECK (limpieza IS NULL OR limpieza IN ('limpio', 'algunos_obstaculos', 'muchos_obstaculos'))");
            DB::statement("ALTER TABLE {$prefijo}sol_terrenos ADD CONSTRAINT {$prefijo}sol_terrenos_distancia_hacienda_chk CHECK (distancia_hacienda_km IS NULL OR distancia_hacienda_km >= 0)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $prefijo = DB::getTablePrefix();

            DB::statement("ALTER TABLE {$prefijo}sol_terrenos DROP CONSTRAINT IF EXISTS {$prefijo}sol_terrenos_distancia_hacienda_chk");
            DB::statement("ALTER TABLE {$prefijo}sol_terrenos DROP CONSTRAINT IF EXISTS {$prefijo}sol_terrenos_limpieza_chk");
        }

        Schema::table('sol_terrenos', function (Blueprint $table) {
            $table->dropUnique('sol_terrenos_uuid_cliente_unique');
            $table->dropColumn(['limpieza', 'distancia_hacienda_km', 'uuid_cliente']);
        });
    }
};
