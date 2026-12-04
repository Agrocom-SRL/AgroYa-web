<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ntf_dispositivos` — módulo NTF. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ntf_dispositivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('token', 512);
            $table->string('plataforma', 10);
            $table->dateTime('ultimo_uso_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['usuario_id'], 'ntf_dispositivos_usuario_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('token_activo', 512)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `token` END')->invisible();
            $table->unique(['token_activo'], 'ntf_dispositivos_token_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ntf_dispositivos`
            ADD CONSTRAINT `{$p}ntf_dispositivos_plataforma_check` CHECK (`plataforma` IN ('android', 'ios'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_dispositivos');
    }
};
