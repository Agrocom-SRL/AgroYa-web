<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `cal_calificaciones` — módulo CAL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_calificaciones', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid_cliente');
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->unsignedBigInteger('cliente_id');
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('autor_rol', 10);
            $table->string('sujeto_tipo', 10);
            $table->unsignedBigInteger('sujeto_id');
            $table->smallInteger('estrellas');
            $table->json('etiquetas');
            $table->text('comentario')->nullable();
            $table->string('estado', 14)->default('visible');
            $table->unsignedBigInteger('moderada_por')->nullable();
            $table->string('causa_moderacion', 30)->nullable();
            $table->text('motivo_moderacion')->nullable();
            $table->dateTime('moderada_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['uuid_cliente'], 'cal_calificaciones_uuid_cliente_unique');
            $table->index(['cliente_id', 'sujeto_tipo', 'estado', 'id'], 'cal_calificaciones_cliente_sujeto_tipo_estado_id_index');
            $table->index(['estado', 'id'], 'cal_calificaciones_estado_id_index');
            $table->index(['proveedor_id', 'sujeto_tipo', 'estado', 'id'], 'cal_calificaciones_proveedor_sujeto_tipo_estado_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('solicitud_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `solicitud_id` END')->invisible();
            $table->string('autor_rol_activo', 10)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `autor_rol` END')->invisible();
            $table->string('sujeto_tipo_activo', 10)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `sujeto_tipo` END')->invisible();
            $table->unsignedBigInteger('sujeto_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `sujeto_id` END')->invisible();
            $table->unique(['solicitud_id_activo', 'autor_rol_activo', 'sujeto_tipo_activo', 'sujeto_id_activo'], 'cal_calificaciones_sujeto_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}cal_calificaciones`
            ADD CONSTRAINT `{$p}cal_calificaciones_autor_rol_check` CHECK (`autor_rol` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}cal_calificaciones_autor_rol_sujeto_tipo_check` CHECK ((((autor_rol = 'cliente') AND (sujeto_tipo <> 'cliente')) OR ((autor_rol = 'proveedor') AND (sujeto_tipo = 'cliente')))),
            ADD CONSTRAINT `{$p}cal_calificaciones_estado_check` CHECK (`estado` IN ('visible', 'en_moderacion', 'oculta')),
            ADD CONSTRAINT `{$p}cal_calificaciones_estrellas_check` CHECK (((estrellas >= 1) AND (estrellas <= 5))),
            ADD CONSTRAINT `{$p}cal_calificaciones_sujeto_tipo_check` CHECK ((`sujeto_tipo` IN ('proveedor', 'operador', 'auxiliar', 'cliente')))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_calificaciones');
    }
};
