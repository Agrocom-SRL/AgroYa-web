<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `man_baterias` — módulo MAN. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('man_baterias', function (Blueprint $table) {
            $table->id();
            $table->string('identificador', 40);
            $table->integer('ciclos_acumulados')->default(0);
            $table->string('estado', 20)->default('activa');
            $table->foreignId('base_id')->nullable()->constrained('per_bases')->restrictOnDelete();
            $table->integer('ciclos_inicial')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['base_id'], 'man_baterias_base_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('identificador_activo', 40)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `identificador` END')->invisible();
            $table->unique(['identificador_activo'], 'man_baterias_identificador_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}man_baterias`
            ADD CONSTRAINT `{$p}man_baterias_ciclos_acumulados_check` CHECK ((ciclos_acumulados >= 0)),
            ADD CONSTRAINT `{$p}man_baterias_ciclos_inicial_check` CHECK ((ciclos_inicial >= 0)),
            ADD CONSTRAINT `{$p}man_baterias_estado_check` CHECK (`estado` IN ('activa', 'retirada', 'mantenimiento'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('man_baterias');
    }
};
