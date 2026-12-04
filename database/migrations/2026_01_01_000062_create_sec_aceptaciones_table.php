<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_aceptaciones` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_aceptaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('documento', 12);
            $table->string('version', 20);
            $table->dateTime('aceptado_en');
            $table->string('app', 12);
            $table->string('uuid_dispositivo', 64)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['usuario_id', 'documento'], 'sec_aceptaciones_usuario_id_documento_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('usuario_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_id` END')->invisible();
            $table->string('documento_activo', 12)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `documento` END')->invisible();
            $table->string('version_activo', 20)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `version` END')->invisible();
            $table->unique(['usuario_id_activo', 'documento_activo', 'version_activo'], 'sec_aceptaciones_usuario_documento_version_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sec_aceptaciones`
            ADD CONSTRAINT `{$p}sec_aceptaciones_documento_check` CHECK (`documento` IN ('terminos', 'privacidad'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_aceptaciones');
    }
};
