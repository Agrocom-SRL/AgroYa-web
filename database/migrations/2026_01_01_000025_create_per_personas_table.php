<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `per_personas` — módulo PER. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('per_personas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('rol', 30);
            $table->foreignId('base_id')->nullable()->constrained('per_bases')->restrictOnDelete();
            $table->boolean('activo')->default(true);
            $table->string('nombres', 80)->nullable();
            $table->string('apellido_paterno', 80)->nullable();
            $table->string('apellido_materno', 80)->nullable();
            $table->string('ci', 20)->nullable();
            $table->string('celular', 20)->nullable();
            $table->string('correo', 150)->nullable();
            $table->string('direccion')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['base_id'], 'per_personas_base_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('ci_activo', 20)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `ci` END')->invisible();
            $table->unique(['ci_activo'], 'per_personas_ci_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}per_personas`
            ADD CONSTRAINT `{$p}per_personas_rol_check` CHECK ((`rol` IN ('operador', 'auxiliar', 'jefe_campo', 'encargado_operaciones', 'dueno')))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('per_personas');
    }
};
