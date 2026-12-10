<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_bloqueos` — módulo NEG (ADR 0047, punto 18). El bloqueo es simétrico y es del par cliente-proveedor: una fila por
 * par con el bloqueo vigente (`vigente` = 1; al deshacerlo pasa a NULL y el par puede bloquearse de nuevo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_bloqueos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->foreignId('proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->string('bloqueado_por', 10);
            $table->foreignId('bloqueador_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->unsignedTinyInteger('vigente')->nullable()->default(1);
            $table->dateTime('desbloqueado_en')->nullable();
            $table->unsignedBigInteger('desbloqueado_por_usuario_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['cliente_usuario_id', 'vigente'], 'neg_bloqueos_cliente_usuario_id_vigente_index');
            $table->index(['proveedor_id', 'vigente'], 'neg_bloqueos_proveedor_id_vigente_index');
            // Único vigente por par: NULL (deshecho) nunca choca en un UNIQUE.
            $table->unique(['cliente_usuario_id', 'proveedor_id', 'vigente'], 'neg_bloqueos_cliente_usuario_proveedor_vigente_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}neg_bloqueos`
            ADD CONSTRAINT `{$p}neg_bloqueos_bloqueado_por_check` CHECK (`bloqueado_por` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}neg_bloqueos_vigente_check` CHECK (`vigente` IS NULL OR `vigente` = 1)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_bloqueos');
    }
};
