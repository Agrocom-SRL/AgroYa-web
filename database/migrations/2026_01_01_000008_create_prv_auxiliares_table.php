<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `prv_auxiliares` — módulo PRV. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_auxiliares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->foreignId('registrado_por_operador_id')->nullable()->constrained('prv_operadores')->restrictOnDelete();
            $table->string('estado', 12)->default('pendiente');
            $table->text('motivo_estado')->nullable();
            $table->foreignId('aprobado_por')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('aprobado_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['proveedor_id', 'estado'], 'prv_auxiliares_proveedor_id_estado_index');
            $table->index(['registrado_por_operador_id'], 'prv_auxiliares_registrado_por_operador_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('usuario_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_id` END')->invisible();
            $table->unique(['usuario_id_activo'], 'prv_auxiliares_usuario_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}prv_auxiliares`
            ADD CONSTRAINT `{$p}prv_auxiliares_estado_check` CHECK (`estado` IN ('pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_auxiliares');
    }
};
