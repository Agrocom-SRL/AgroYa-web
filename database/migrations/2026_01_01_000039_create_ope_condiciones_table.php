<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_condiciones` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_condiciones', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('trabajo_id')->constrained('ope_trabajos')->restrictOnDelete();
            $table->foreignId('sesion_id')->constrained('ope_sesiones')->restrictOnDelete();
            $table->string('momento', 20)->default('inicio_sesion');
            $table->decimal('viento_kmh', 5, 2);
            $table->decimal('temperatura_c', 5, 2);
            $table->decimal('humedad_pct', 5, 2);
            $table->boolean('autorizado');
            $table->text('observacion_agronomo')->nullable();
            $table->string('firma_observacion')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['sesion_id'], 'ope_condiciones_sesion_id_index');
            $table->index(['trabajo_id', 'momento'], 'ope_condiciones_trabajo_id_momento_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['uuid_cliente_activo'], 'ope_condiciones_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_condiciones`
            ADD CONSTRAINT `{$p}ope_condiciones_humedad_pct_check` CHECK (((humedad_pct >= 0) AND (humedad_pct <= 100))),
            ADD CONSTRAINT `{$p}ope_condiciones_momento_check` CHECK ((momento = 'inicio_sesion')),
            ADD CONSTRAINT `{$p}ope_condiciones_autorizado_observacion_check` CHECK (((autorizado = true) OR ((observacion_agronomo IS NOT NULL) AND (firma_observacion IS NOT NULL)))),
            ADD CONSTRAINT `{$p}ope_condiciones_temperatura_c_check` CHECK (((temperatura_c > -10) AND (temperatura_c < 60))),
            ADD CONSTRAINT `{$p}ope_condiciones_viento_kmh_check` CHECK ((viento_kmh >= 0))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_condiciones');
    }
};
