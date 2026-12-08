<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** `cal_restriccion_resoluciones` — módulo CAL. La decisión de un administrador sobre una restricción propuesta (confirma, rechaza o levanta); un registro suyo por decisión (ADR 0057). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_restriccion_resoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restriccion_id')->constrained('cal_restricciones')->restrictOnDelete();
            $table->string('decision', 12);
            $table->dateTime('desde')->nullable();
            $table->dateTime('hasta')->nullable();
            $table->text('motivo');
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['restriccion_id', 'id'], 'cal_restriccion_resoluciones_restriccion_id_id_index');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement("ALTER TABLE `{$p}cal_restriccion_resoluciones` ADD CONSTRAINT `{$p}cal_restriccion_resoluciones_decision_check` CHECK (`decision` IN ('confirmada', 'rechazada', 'levantada'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_restriccion_resoluciones');
    }
};
