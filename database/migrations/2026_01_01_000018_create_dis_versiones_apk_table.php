<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `dis_versiones_apk` — módulo DIS. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dis_versiones_apk', function (Blueprint $table) {
            $table->id();
            $table->string('version', 20);
            $table->integer('version_code');
            $table->string('url_apk');
            $table->string('estado', 20)->default('pendiente');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('estado_autorizada', 20)->nullable()->virtualAs('CASE WHEN `estado` = \'autorizada\' AND `deleted_at` IS NULL THEN `estado` END')->invisible();
            $table->integer('version_code_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `version_code` END')->invisible();
            $table->string('version_activo', 20)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `version` END')->invisible();
            $table->unique(['estado_autorizada'], 'dis_versiones_apk_estado_autorizada_unique');
            $table->unique(['version_code_activo'], 'dis_versiones_apk_version_code_activo_unique');
            $table->unique(['version_activo'], 'dis_versiones_apk_version_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}dis_versiones_apk`
            ADD CONSTRAINT `{$p}dis_versiones_apk_estado_check` CHECK (`estado` IN ('pendiente', 'autorizada', 'rechazada')),
            ADD CONSTRAINT `{$p}dis_versiones_apk_version_code_check` CHECK ((version_code > 0))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('dis_versiones_apk');
    }
};
