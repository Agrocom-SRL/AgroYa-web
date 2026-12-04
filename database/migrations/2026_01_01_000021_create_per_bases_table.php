<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `per_bases` — módulo PER. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('per_bases', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->string('ubicacion', 200)->nullable();
            $table->decimal('latitud', 9, 6)->nullable();
            $table->decimal('longitud', 9, 6)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}per_bases`
            ADD CONSTRAINT `{$p}per_bases_latitud_check` CHECK (((latitud IS NULL) OR ((latitud >= -90) AND (latitud <= 90)))),
            ADD CONSTRAINT `{$p}per_bases_longitud_check` CHECK (((longitud IS NULL) OR ((longitud >= -180) AND (longitud <= 180))))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('per_bases');
    }
};
