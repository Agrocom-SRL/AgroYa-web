<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_solicitudes_cambio_datos` — módulo SEC (ADR 0088). Pedido de una cuenta de app para cambiar sus datos personales
 * después de su única edición directa: guarda los datos de antes y los propuestos, el motivo de la persona y la resolución del
 * administrador (`pendiente` → `aprobada` | `rechazada`, con motivo de rechazo visible para la persona).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_solicitudes_cambio_datos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('estado', 12)->default('pendiente');
            $table->string('motivo', 1000);
            $table->json('datos_anteriores');
            $table->json('datos_propuestos');
            $table->string('motivo_rechazo', 1000)->nullable();
            $table->unsignedBigInteger('resuelta_por')->nullable();
            $table->dateTime('resuelta_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['usuario_id', 'estado'], 'sec_solicitudes_cambio_datos_usuario_id_estado_index');
            $table->index(['estado', 'created_at'], 'sec_solicitudes_cambio_datos_estado_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_solicitudes_cambio_datos');
    }
};
