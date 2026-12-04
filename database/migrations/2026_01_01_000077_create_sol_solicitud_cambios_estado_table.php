<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_solicitud_cambios_estado` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_solicitud_cambios_estado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->string('estado_anterior', 24)->nullable();
            $table->string('estado_nuevo', 24);
            $table->string('origen', 14);
            $table->foreignId('actor_usuario_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->text('motivo')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['solicitud_id', 'id'], 'sol_solicitud_cambios_estado_solicitud_id_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sol_solicitud_cambios_estado`
            ADD CONSTRAINT `{$p}sol_solicitud_cambios_estado_origen_check` CHECK (`origen` IN ('cliente', 'proveedor', 'administrador', 'sistema'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_solicitud_cambios_estado');
    }
};
