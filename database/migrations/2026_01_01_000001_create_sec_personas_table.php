<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_personas` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_personas', function (Blueprint $table) {
            $table->id();
            $table->string('documento_tipo', 20);
            $table->string('documento_numero', 40);
            $table->string('nombres', 80);
            $table->string('apellidos', 80);
            $table->date('fecha_nacimiento')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('documento_tipo_activo', 20)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `documento_tipo` END')->invisible();
            $table->string('documento_numero_activo', 40)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `documento_numero` END')->invisible();
            $table->unique(['documento_tipo_activo', 'documento_numero_activo'], 'sec_personas_documento_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sec_personas`
            ADD CONSTRAINT `{$p}sec_personas_documento_tipo_check` CHECK (`documento_tipo` IN ('ci', 'pasaporte', 'licencia_conducir'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_personas');
    }
};
