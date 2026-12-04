<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `flo_drones` — módulo FLO. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flo_drones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dueno_proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('operador_proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('ope_dron_id')->nullable()->constrained('ope_drones')->restrictOnDelete();
            $table->string('marca', 60);
            $table->string('modelo', 60);
            $table->string('numero_serie', 60);
            $table->decimal('capacidad_tanque_l', 6, 2);
            $table->decimal('ancho_pasada_m', 5, 2);
            $table->integer('ciclos_bateria')->default(0);
            $table->string('estado', 12)->default('pendiente');
            $table->text('motivo_estado')->nullable();
            $table->string('origen', 20);
            $table->foreignId('aprobado_por')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('aprobado_en')->nullable();
            $table->smallInteger('anio')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['dueno_proveedor_id'], 'flo_drones_dueno_proveedor_id_index');
            $table->index(['operador_proveedor_id', 'estado'], 'flo_drones_operador_proveedor_id_estado_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('numero_serie_activo', 60)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `numero_serie` END')->invisible();
            $table->unsignedBigInteger('ope_dron_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `ope_dron_id` END')->invisible();
            $table->unique(['numero_serie_activo'], 'flo_drones_numero_serie_activo_unique');
            $table->unique(['ope_dron_id_activo'], 'flo_drones_ope_dron_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}flo_drones`
            ADD CONSTRAINT `{$p}flo_drones_ancho_pasada_m_check` CHECK ((ancho_pasada_m > 0)),
            ADD CONSTRAINT `{$p}flo_drones_capacidad_tanque_l_check` CHECK ((capacidad_tanque_l > 0)),
            ADD CONSTRAINT `{$p}flo_drones_estado_check` CHECK (`estado` IN ('pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja')),
            ADD CONSTRAINT `{$p}flo_drones_origen_check` CHECK (`origen` IN ('flota_agrocom', 'vendido_por_agrocom', 'externo'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('flo_drones');
    }
};
