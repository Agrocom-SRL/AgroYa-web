<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_reservas` — módulo NEG (ADR 0120). La reserva de una solicitud preferente en un ciclo de avisos: hasta cuándo dura, cuándo
 * se dio por terminada y por qué. Se decide una sola vez, al abrir la solicitud.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_reservas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->unsignedSmallInteger('ciclo')->default(1);
            $table->dateTime('hasta');
            $table->dateTime('liberada_en')->nullable();
            $table->string('motivo_liberacion', 12)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['solicitud_id', 'ciclo'], 'neg_reservas_solicitud_id_ciclo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}neg_reservas`
            ADD CONSTRAINT `{$p}neg_reservas_motivo_liberacion_check` CHECK (`motivo_liberacion` IN ('vencida', 'omitida', 'sin_equipo', 'urgente'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_reservas');
    }
};
