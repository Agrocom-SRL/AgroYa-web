<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `flo_equipos` — módulo FLO. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flo_equipos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('operador_id')->constrained('prv_operadores')->restrictOnDelete();
            $table->foreignId('dron_id')->constrained('flo_drones')->restrictOnDelete();
            $table->foreignId('auxiliar_id')->nullable()->constrained('prv_auxiliares')->restrictOnDelete();
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['auxiliar_id'], 'flo_equipos_auxiliar_id_index');
            $table->index(['proveedor_id', 'vigente_hasta'], 'flo_equipos_proveedor_id_vigente_hasta_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('dron_id_abierto')->nullable()->virtualAs('CASE WHEN `vigente_hasta` IS NULL AND `deleted_at` IS NULL THEN `dron_id` END')->invisible();
            $table->unsignedBigInteger('operador_id_abierto')->nullable()->virtualAs('CASE WHEN `vigente_hasta` IS NULL AND `deleted_at` IS NULL THEN `operador_id` END')->invisible();
            $table->unique(['dron_id_abierto'], 'flo_equipos_dron_id_abierto_unique');
            $table->unique(['operador_id_abierto'], 'flo_equipos_operador_id_abierto_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}flo_equipos`
            ADD CONSTRAINT `{$p}flo_equipos_vigente_hasta_vigente_desde_check` CHECK (((vigente_hasta IS NULL) OR (vigente_hasta >= vigente_desde)))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('flo_equipos');
    }
};
