<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0058: rango de inicio acordado (congelado al adjudicar), «Trabajo iniciado» marcado a mano por una de las
 * partes, y la causa y el tramo con que se rescindió. Los servicios ya adjudicados toman su rango de la fecha deseada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->date('inicio_desde')->nullable();
            $table->date('inicio_hasta')->nullable();
            $table->string('iniciada_por', 10)->nullable();
            $table->unsignedBigInteger('iniciada_por_usuario_id')->nullable();
            $table->string('rescision_causa', 30)->nullable();
            $table->string('rescision_tramo', 12)->nullable();
            $table->dateTime('inicio_vencido_avisado_en')->nullable();
        });

        DB::table('sol_solicitudes_servicio')
            ->whereIn('estado', ['adjudicada', 'en_ejecucion'])
            ->whereNotNull('ventana_desde')
            ->update(['inicio_desde' => DB::raw('ventana_desde'), 'inicio_hasta' => DB::raw('ventana_hasta')]);

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        // El mutuo acuerdo (ADR 0058) es un valor más de `rescindida_por`.
        DB::statement("ALTER TABLE `{$p}sol_solicitudes_servicio` DROP CONSTRAINT `{$p}sol_solicitudes_servicio_rescindida_por_check`");
        DB::statement("ALTER TABLE `{$p}sol_solicitudes_servicio` ADD CONSTRAINT `{$p}sol_solicitudes_servicio_rescindida_por_check` CHECK (((rescindida_por IS NULL) OR `rescindida_por` IN ('cliente', 'proveedor', 'mutuo')))");
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sol_solicitudes_servicio`
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_iniciada_por_check` CHECK (((iniciada_por IS NULL) OR `iniciada_por` IN ('cliente', 'proveedor'))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_rescision_causa_check` CHECK (((rescision_causa IS NULL) OR `rescision_causa` IN ('propia', 'fuerza_mayor', 'incumplimiento_contraparte', 'mutuo_acuerdo'))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_rescision_tramo_check` CHECK (((rescision_tramo IS NULL) OR `rescision_tramo` IN ('gracia', 'anticipada', 'cercana', 'iniciada', 'sin_tramo')))
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}sol_solicitudes_servicio` DROP CONSTRAINT `{$p}sol_solicitudes_servicio_iniciada_por_check`, DROP CONSTRAINT `{$p}sol_solicitudes_servicio_rescision_causa_check`, DROP CONSTRAINT `{$p}sol_solicitudes_servicio_rescision_tramo_check`");
            DB::statement("ALTER TABLE `{$p}sol_solicitudes_servicio` DROP CONSTRAINT `{$p}sol_solicitudes_servicio_rescindida_por_check`");
            DB::statement("ALTER TABLE `{$p}sol_solicitudes_servicio` ADD CONSTRAINT `{$p}sol_solicitudes_servicio_rescindida_por_check` CHECK (((rescindida_por IS NULL) OR `rescindida_por` IN ('cliente', 'proveedor')))");
        }

        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->dropColumn(['inicio_desde', 'inicio_hasta', 'iniciada_por', 'iniciada_por_usuario_id', 'rescision_causa', 'rescision_tramo', 'inicio_vencido_avisado_en']);
        });
    }
};
