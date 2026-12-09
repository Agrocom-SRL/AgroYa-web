<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sop_ticket_cambios_estado` — módulo SOP (tickets de soporte, ADR 0057).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_ticket_cambios_estado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('sop_tickets')->restrictOnDelete();
            $table->string('estado_anterior', 12)->nullable();
            $table->string('estado_nuevo', 12);
            $table->unsignedBigInteger('actor_usuario_id')->nullable();
            $table->string('actor_rol', 10);
            $table->text('motivo')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['ticket_id', 'id'], 'sop_ticket_cambios_estado_ticket_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_ticket_cambios_estado');
    }
};
