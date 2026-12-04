<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `prv_historial_estados` — módulo PRV. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_historial_estados', function (Blueprint $table) {
            $table->id();
            $table->string('sujeto_tipo', 12);
            $table->unsignedBigInteger('sujeto_id');
            $table->string('estado_anterior', 12);
            $table->string('estado_nuevo', 12);
            $table->string('accion', 12);
            $table->string('origen', 14);
            $table->foreignId('actor_usuario_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->text('motivo')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['sujeto_tipo', 'sujeto_id', 'id'], 'prv_historial_estados_sujeto_tipo_sujeto_id_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}prv_historial_estados`
            ADD CONSTRAINT `{$p}prv_historial_estados_origen_check` CHECK (`origen` IN ('administrador', 'solicitante', 'sistema')),
            ADD CONSTRAINT `{$p}prv_historial_estados_sujeto_tipo_check` CHECK ((`sujeto_tipo` IN ('proveedor', 'operador', 'auxiliar')))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_historial_estados');
    }
};
