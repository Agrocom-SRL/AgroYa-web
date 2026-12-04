<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `flo_dron_fotos` — módulo FLO. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flo_dron_fotos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dron_id')->constrained('flo_drones')->restrictOnDelete();
            $table->string('tipo', 16);
            $table->string('archivo');
            $table->string('estado', 12)->default('en_revision');
            $table->text('motivo')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('revisado_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['dron_id', 'estado'], 'flo_dron_fotos_dron_id_estado_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}flo_dron_fotos`
            ADD CONSTRAINT `{$p}flo_dron_fotos_estado_check` CHECK (`estado` IN ('en_revision', 'aprobada', 'rechazada')),
            ADD CONSTRAINT `{$p}flo_dron_fotos_tipo_check` CHECK (`tipo` IN ('frontal', 'lateral', 'placa_serie', 'otra'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('flo_dron_fotos');
    }
};
