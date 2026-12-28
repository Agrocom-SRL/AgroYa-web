<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_solicitud_avances`: fotos del avance de un trabajo adjudicado (ADR 0104). Tabla nueva; no recicla las
 * `neg_avances` ni `neg_evidencias` que retiró el ADR 0052. `uuid_cliente` es único aunque la foto se haya quitado: el
 * reintento de una subida vieja no la vuelve a crear. `avisado_en` marca la foto que avisó al cliente, para agrupar avisos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_solicitud_avances', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36)->unique();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('archivo');
            $table->string('hash', 64);
            $table->integer('bytes');
            $table->string('comentario', 280)->nullable();
            $table->dateTime('avisado_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['solicitud_id', 'id'], 'sol_solicitud_avances_solicitud_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_solicitud_avances');
    }
};
