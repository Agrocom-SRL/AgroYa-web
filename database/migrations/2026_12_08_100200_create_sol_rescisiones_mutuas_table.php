<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_rescisiones_mutuas` — módulo SOL (ADR 0057). Una parte propone terminar el trabajo de común acuerdo y la otra lo
 * confirma en 48 h; confirmado, el trabajo se rescinde sin penalización. Si no, quien propuso rescinde por la vía normal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_rescisiones_mutuas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->string('propuesta_por', 10);
            $table->foreignId('proponente_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->text('motivo');
            $table->string('estado', 12)->default('pendiente');
            $table->dateTime('vence_en');
            $table->foreignId('respondida_por_usuario_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('respondida_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['solicitud_id', 'estado'], 'sol_rescisiones_mutuas_solicitud_id_estado_index');
            $table->index(['estado', 'vence_en'], 'sol_rescisiones_mutuas_estado_vence_en_index');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sol_rescisiones_mutuas`
            ADD CONSTRAINT `{$p}sol_rescisiones_mutuas_propuesta_por_check` CHECK (`propuesta_por` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}sol_rescisiones_mutuas_estado_check` CHECK (`estado` IN ('pendiente', 'aceptada', 'rechazada', 'vencida'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_rescisiones_mutuas');
    }
};
