<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ope_pausas` — módulo OPE. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ope_pausas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sesion_id')->constrained('ope_sesiones')->restrictOnDelete();
            $table->string('causa', 30);
            $table->dateTime('inicio');
            $table->dateTime('fin');
            $table->integer('duracion_minutos');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['causa'], 'ope_pausas_causa_index');
            $table->index(['sesion_id'], 'ope_pausas_sesion_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ope_pausas`
            ADD CONSTRAINT `{$p}ope_pausas_causa_chk` CHECK (`causa` IN ('clima', 'imprevisto_del_cliente', 'cambio_lote_cliente', 'falla_equipo', 'logistica')),
            ADD CONSTRAINT `{$p}ope_pausas_duracion_minutos_chk` CHECK ((duracion_minutos > 0)),
            ADD CONSTRAINT `{$p}ope_pausas_fin_posterior_a_inicio_chk` CHECK ((fin > inicio))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ope_pausas');
    }
};
