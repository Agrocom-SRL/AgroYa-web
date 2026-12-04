<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_clientes` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tipo', 10);
            $table->string('razon_social', 150);
            $table->string('documento_fiscal', 30)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('estado', 12)->default('pendiente');
            $table->decimal('calificacion_promedio', 3, 2)->default(0);
            $table->integer('calificaciones_conteo')->default(0);
            $table->dateTime('aviso_calificacion_en')->nullable();
            $table->dateTime('publicacion_limitada_en')->nullable();
            $table->text('motivo_estado')->nullable();
            $table->unsignedBigInteger('aprobado_por')->nullable();
            $table->dateTime('aprobado_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('documento_fiscal_activo', 30)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `documento_fiscal` END')->invisible();
            $table->unsignedBigInteger('usuario_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_id` END')->invisible();
            $table->unique(['documento_fiscal_activo'], 'sol_clientes_documento_fiscal_activo_unique');
            $table->unique(['usuario_id_activo'], 'sol_clientes_usuario_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sol_clientes`
            ADD CONSTRAINT `{$p}sol_clientes_calificacion_promedio_check` CHECK (((calificacion_promedio >= 0) AND (calificacion_promedio <= 5))),
            ADD CONSTRAINT `{$p}sol_clientes_estado_check` CHECK (`estado` IN ('pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja')),
            ADD CONSTRAINT `{$p}sol_clientes_tipo_check` CHECK (`tipo` IN ('persona', 'empresa'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_clientes');
    }
};
