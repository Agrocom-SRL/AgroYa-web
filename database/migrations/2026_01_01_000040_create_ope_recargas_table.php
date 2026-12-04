<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_recargas` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_recargas', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('sesion_id')->constrained('ope_sesiones')->restrictOnDelete();
            $table->smallInteger('secuencia');
            $table->decimal('litros_caldo', 10, 2);
            $table->string('bateria_saliente_id');
            $table->decimal('temperatura_bateria_c', 5, 2);
            $table->boolean('alerta_temperatura');
            $table->string('motivo_retraso_caldo', 30)->nullable();
            $table->dateTime('hora_retraso')->nullable();
            $table->decimal('litros_combustible_generador', 10, 2)->nullable();
            $table->dateTime('hora');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['sesion_id', 'secuencia'], 'ope_recargas_sesion_id_secuencia_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['uuid_cliente_activo'], 'ope_recargas_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_recargas`
            ADD CONSTRAINT `{$p}ope_recargas_litros_combustible_generador_check` CHECK (((litros_combustible_generador IS NULL) OR (litros_combustible_generador >= 0))),
            ADD CONSTRAINT `{$p}ope_recargas_litros_caldo_check` CHECK ((litros_caldo >= 0)),
            ADD CONSTRAINT `{$p}ope_recargas_motivo_retraso_caldo_check` CHECK (((motivo_retraso_caldo IS NULL) OR `motivo_retraso_caldo` IN ('filtro_tapado', 'grumos', 'decantacion', 'espuma', 'color_olor_anormal'))),
            ADD CONSTRAINT `{$p}ope_recargas_secuencia_check` CHECK ((secuencia >= 1))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_recargas');
    }
};
