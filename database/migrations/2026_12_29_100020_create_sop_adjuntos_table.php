<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sop_adjuntos` — módulo SOP (tickets de soporte, ADR 0057).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_adjuntos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('sop_tickets')->restrictOnDelete();
            // Nulo: es una captura del ticket original; con valor, del mensaje.
            $table->unsignedBigInteger('mensaje_id')->nullable();
            $table->unsignedBigInteger('subido_por_usuario_id');
            $table->string('archivo', 255);
            $table->string('mime', 60);
            $table->unsignedInteger('peso');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['ticket_id', 'id'], 'sop_adjuntos_ticket_id_id_index');
            $table->index(['mensaje_id'], 'sop_adjuntos_mensaje_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_adjuntos');
    }
};
