<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_terrenos` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_terrenos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('sol_clientes')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->json('geometria')->nullable();
            $table->decimal('hectareas', 12, 4);
            $table->string('cultivo', 80)->nullable();
            $table->text('referencias_acceso')->nullable();
            $table->text('colindantes_sensibles')->nullable();
            $table->boolean('acceso_dificil')->default(false);
            $table->string('departamento_codigo', 2)->nullable();
            $table->string('provincia_codigo', 4)->nullable();
            $table->string('municipio', 120)->nullable();
            $table->string('comunidad', 120)->nullable();
            $table->string('limpieza', 20)->nullable();
            $table->decimal('distancia_hacienda_km', 8, 2)->nullable();
            $table->uuid('uuid_cliente')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->foreign('departamento_codigo', 'sol_terrenos_departamento_codigo_foreign')->references('codigo')->on('sol_departamentos')->onDelete('restrict');
            $table->foreign(['departamento_codigo', 'provincia_codigo'], 'sol_terrenos_departamento_provincia_foreign')->references(['departamento_codigo', 'codigo'])->on('sol_provincias')->onDelete('restrict');
            $table->unique(['uuid_cliente'], 'sol_terrenos_uuid_cliente_unique');
            $table->index(['cliente_id'], 'sol_terrenos_cliente_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sol_terrenos`
            ADD CONSTRAINT `{$p}sol_terrenos_distancia_hacienda_km_check` CHECK (((distancia_hacienda_km IS NULL) OR (distancia_hacienda_km >= 0))),
            ADD CONSTRAINT `{$p}sol_terrenos_hectareas_check` CHECK ((hectareas > 0)),
            ADD CONSTRAINT `{$p}sol_terrenos_limpieza_check` CHECK (((limpieza IS NULL) OR `limpieza` IN ('limpio', 'algunos_obstaculos', 'muchos_obstaculos'))),
            ADD CONSTRAINT `{$p}sol_terrenos_provincia_codigo_departamento_codigo_check` CHECK (((provincia_codigo IS NULL) OR (departamento_codigo IS NOT NULL)))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_terrenos');
    }
};
