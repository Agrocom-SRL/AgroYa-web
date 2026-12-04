<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `prv_operadores` — módulo PRV. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_operadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('licencia_numero', 40)->nullable();
            $table->date('licencia_vence')->nullable();
            $table->string('categoria_habilitacion', 40)->nullable();
            $table->string('estado', 12)->default('pendiente');
            $table->text('motivo_estado')->nullable();
            $table->foreignId('aprobado_por')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('aprobado_en')->nullable();
            $table->string('disponibilidad', 12)->default('disponible');
            $table->dateTime('disponibilidad_cambiada_en')->nullable();
            $table->foreignId('disponibilidad_cambiada_por')->nullable()->constrained('sec_usuarios', 'id', 'prv_operadores_disponibilidad_cambiada_por_foreign')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['proveedor_id', 'estado'], 'prv_operadores_proveedor_id_estado_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('usuario_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_id` END')->invisible();
            $table->unique(['usuario_id_activo'], 'prv_operadores_usuario_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}prv_operadores`
            ADD CONSTRAINT `{$p}prv_operadores_disponibilidad_check` CHECK (`disponibilidad` IN ('disponible', 'ocupado', 'en_trabajo')),
            ADD CONSTRAINT `{$p}prv_operadores_estado_check` CHECK (`estado` IN ('pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_operadores');
    }
};
