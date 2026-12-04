<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_drones` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_drones', function (Blueprint $table) {
            $table->id();
            $table->string('identificador', 40);
            $table->string('modelo', 40)->nullable();
            $table->decimal('capacidad_l', 5, 2)->nullable();
            $table->decimal('capacidad_kg', 6, 2)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('identificador_activo', 40)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `identificador` END')->invisible();
            $table->unique(['identificador_activo'], 'ope_drones_identificador_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_drones`
            ADD CONSTRAINT `{$p}ope_drones_capacidad_l_check` CHECK (((capacidad_l IS NULL) OR `capacidad_l` IN (30, 50, 60)))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_drones');
    }
};
