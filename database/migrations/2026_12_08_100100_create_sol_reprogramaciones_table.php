<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_reprogramaciones` — módulo SOL (ADR 0058). Una parte propone un rango de inicio nuevo y la otra lo acepta o rechaza
 * en 48 h. Aceptada, el rango de la solicitud cambia sin penalización; rechazada o vencida, sigue el vigente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_reprogramaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->string('propuesta_por', 10);
            $table->foreignId('proponente_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->date('inicio_desde');
            $table->date('inicio_hasta');
            $table->text('motivo')->nullable();
            $table->string('estado', 12)->default('pendiente');
            $table->dateTime('vence_en');
            $table->foreignId('respondida_por_usuario_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('respondida_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['solicitud_id', 'estado'], 'sol_reprogramaciones_solicitud_id_estado_index');
            $table->index(['estado', 'vence_en'], 'sol_reprogramaciones_estado_vence_en_index');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sol_reprogramaciones`
            ADD CONSTRAINT `{$p}sol_reprogramaciones_propuesta_por_check` CHECK (`propuesta_por` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}sol_reprogramaciones_estado_check` CHECK (`estado` IN ('pendiente', 'aceptada', 'rechazada', 'vencida'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_reprogramaciones');
    }
};
