<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `plt_configuraciones` — módulo PLT. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plt_configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 150);
            $table->text('valor')->nullable();
            $table->string('grupo', 30);
            $table->string('descripcion')->nullable();
            $table->boolean('es_secreto')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('clave_activo', 150)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `clave` END')->invisible();
            $table->unique(['clave_activo'], 'plt_configuraciones_clave_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}plt_configuraciones`
            ADD CONSTRAINT `{$p}plt_configuraciones_grupo_check` CHECK (`grupo` IN ('mapas', 'correo', 'integraciones'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('plt_configuraciones');
    }
};
