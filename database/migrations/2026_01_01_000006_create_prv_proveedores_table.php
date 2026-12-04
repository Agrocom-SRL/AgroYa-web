<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `prv_proveedores` — módulo PRV. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_proveedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_titular_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tipo', 14);
            $table->string('razon_social', 150);
            $table->string('documento_fiscal', 30)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('estado', 12)->default('pendiente');
            $table->text('motivo_estado')->nullable();
            $table->decimal('calificacion_promedio', 3, 2)->default(0);
            $table->integer('calificaciones_conteo')->default(0);
            $table->decimal('tasa_aceptacion', 5, 4)->default(1);
            $table->decimal('tasa_cancelacion', 5, 4)->default(0);
            $table->foreignId('aprobado_por')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('aprobado_en')->nullable();
            $table->string('nombres', 80)->nullable();
            $table->string('apellidos', 80)->nullable();
            $table->string('documento_identidad', 30)->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->string('foto_perfil')->nullable();
            $table->string('disponibilidad', 12)->default('disponible');
            $table->dateTime('disponibilidad_cambiada_en')->nullable();
            $table->foreignId('disponibilidad_cambiada_por')->nullable()->constrained('sec_usuarios', 'id', 'prv_proveedores_disponibilidad_cambiada_por_foreign')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['estado', 'tipo'], 'prv_proveedores_estado_tipo_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('documento_fiscal_activo', 30)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `documento_fiscal` END')->invisible();
            $table->string('tipo_propio', 14)->nullable()->virtualAs('CASE WHEN `tipo` = \'propio\' AND `deleted_at` IS NULL THEN `tipo` END')->invisible();
            $table->unsignedBigInteger('usuario_titular_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_titular_id` END')->invisible();
            $table->unique(['documento_fiscal_activo'], 'prv_proveedores_documento_fiscal_activo_unique');
            $table->unique(['tipo_propio'], 'prv_proveedores_tipo_propio_unique');
            $table->unique(['usuario_titular_id_activo'], 'prv_proveedores_usuario_titular_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}prv_proveedores`
            ADD CONSTRAINT `{$p}prv_proveedores_calificacion_promedio_check` CHECK (((calificacion_promedio >= 0) AND (calificacion_promedio <= 5))),
            ADD CONSTRAINT `{$p}prv_proveedores_disponibilidad_check` CHECK (`disponibilidad` IN ('disponible', 'ocupado', 'en_trabajo')),
            ADD CONSTRAINT `{$p}prv_proveedores_estado_check` CHECK (`estado` IN ('pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja')),
            ADD CONSTRAINT `{$p}prv_proveedores_tasa_aceptacion_tasa_cancelacion_check` CHECK ((((tasa_aceptacion >= 0) AND (tasa_aceptacion <= 1)) AND ((tasa_cancelacion >= 0) AND (tasa_cancelacion <= 1)))),
            ADD CONSTRAINT `{$p}prv_proveedores_tipo_check` CHECK (`tipo` IN ('propio', 'independiente', 'tercero'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_proveedores');
    }
};
