<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `cal_penalizaciones` — módulo CAL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_penalizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->string('parte', 10);
            $table->unsignedBigInteger('cliente_id');
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tipo', 20)->default('rescision');
            $table->text('motivo');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['cliente_id', 'parte', 'id'], 'cal_penalizaciones_cliente_id_parte_id_index');
            $table->index(['proveedor_id', 'parte', 'id'], 'cal_penalizaciones_proveedor_id_parte_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('solicitud_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `solicitud_id` END')->invisible();
            $table->string('parte_activo', 10)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `parte` END')->invisible();
            $table->unique(['solicitud_id_activo', 'parte_activo'], 'cal_penalizaciones_solicitud_id_parte_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}cal_penalizaciones`
            ADD CONSTRAINT `{$p}cal_penalizaciones_parte_check` CHECK (`parte` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}cal_penalizaciones_tipo_check` CHECK ((tipo = 'rescision'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_penalizaciones');
    }
};
