<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sop_tickets` — módulo SOP (tickets de soporte, ADR 0057).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tipo_cuenta', 10);
            $table->string('app', 10);
            $table->string('version_app', 30)->nullable();
            $table->string('categoria', 20);
            $table->string('asunto', 120);
            $table->text('detalle');
            $table->unsignedBigInteger('solicitud_id')->nullable();
            $table->string('estado', 12)->default('abierto');
            $table->unsignedBigInteger('atendido_por')->nullable();
            $table->dateTime('ultima_actividad_en');
            $table->dateTime('cerrado_en')->nullable();
            $table->string('cerrado_por_rol', 10)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['usuario_id', 'id'], 'sop_tickets_usuario_id_id_index');
            $table->index(['estado', 'id'], 'sop_tickets_estado_id_index');
            $table->index(['solicitud_id'], 'sop_tickets_solicitud_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sop_tickets`
            ADD CONSTRAINT `{$p}sop_tickets_estado_check` CHECK (`estado` IN ('abierto', 'en_atencion', 'respondido', 'cerrado')),
            ADD CONSTRAINT `{$p}sop_tickets_categoria_check` CHECK (`categoria` IN ('reclamo', 'queja', 'sugerencia', 'consulta', 'problema_tecnico')),
            ADD CONSTRAINT `{$p}sop_tickets_app_check` CHECK (`app` IN ('cliente', 'operador')),
            ADD CONSTRAINT `{$p}sop_tickets_tipo_cuenta_check` CHECK (`tipo_cuenta` IN ('cliente', 'proveedor'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_tickets');
    }
};
