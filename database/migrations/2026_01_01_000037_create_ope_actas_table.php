<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_actas` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_actas', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('trabajo_id')->constrained('ope_trabajos')->restrictOnDelete();
            $table->decimal('hectareas_conformadas', 10, 2);
            $table->string('pdf_path')->nullable();
            $table->string('firmante')->nullable();
            $table->dateTime('fecha_firma')->nullable();
            $table->foreignId('evidencia_firma_id')->nullable()->constrained('ope_evidencias')->nullOnDelete();
            $table->string('observaciones', 500)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['trabajo_id'], 'ope_actas_trabajo_id_unique');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('evidencia_firma_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `evidencia_firma_id` END')->invisible();
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['evidencia_firma_id_activo'], 'ope_actas_evidencia_firma_id_activo_unique');
            $table->unique(['uuid_cliente_activo'], 'ope_actas_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_actas`
            ADD CONSTRAINT `{$p}ope_actas_estado_check` CHECK (`estado` IN ('pendiente', 'firmada')),
            ADD CONSTRAINT `{$p}ope_actas_hectareas_conformadas_check` CHECK ((hectareas_conformadas >= 0))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_actas');
    }
};
