<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_evidencias` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_evidencias', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->string('tipo', 40);
            $table->string('archivo_url');
            $table->string('hash', 64);
            $table->foreignId('subido_por')->nullable()->constrained('per_personas')->nullOnDelete();
            $table->dateTime('fecha');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['tipo'], 'ope_evidencias_tipo_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['uuid_cliente_activo'], 'ope_evidencias_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_evidencias`
            ADD CONSTRAINT `{$p}ope_evidencias_tipo_check` CHECK (`tipo` IN ('captura_rc', 'imagen_campo', 'foto_incidencia', 'comprobante', 'firma_acta', 'foto_control', 'foto_ciclo_bateria_balanceo', 'foto_dron_limpio'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_evidencias');
    }
};
