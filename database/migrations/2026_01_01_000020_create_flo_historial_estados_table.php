<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `flo_historial_estados` — módulo FLO. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flo_historial_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dron_id')->constrained('flo_drones')->restrictOnDelete();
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
            $table->index(['dron_id', 'id'], 'flo_historial_estados_dron_id_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}flo_historial_estados`
            ADD CONSTRAINT `{$p}flo_historial_estados_origen_check` CHECK (`origen` IN ('administrador', 'solicitante', 'sistema'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('flo_historial_estados');
    }
};
