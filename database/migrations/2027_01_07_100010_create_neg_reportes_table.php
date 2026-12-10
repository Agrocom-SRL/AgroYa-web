<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_reportes` — módulo NEG (ADR 0047, puntos 15 a 17). Un reporte de conducta sobre un mensaje, una foto del chat o la
 * conversación. `clave_abierta` vale `mensaje:<id>` o `conversacion:<solicitud>` mientras el reporte está abierto y NULL al
 * resolverlo: el UNIQUE con el reportante hace idempotente reportar lo mismo dos veces y deja reportarlo de nuevo después.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_reportes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('reportante_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('reportante_rol', 10);
            $table->foreignId('reportado_usuario_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('objeto', 12);
            $table->foreignId('mensaje_id')->nullable()->constrained('neg_mensajes')->restrictOnDelete();
            $table->string('motivo', 30);
            $table->string('detalle', 280)->nullable();
            $table->boolean('consentimiento_lectura')->default(false);
            $table->string('estado', 10)->default('abierto');
            $table->string('clave_abierta', 40)->nullable();
            $table->string('resolucion', 20)->nullable();
            $table->string('resolucion_motivo', 500)->nullable();
            $table->unsignedBigInteger('resuelto_por')->nullable();
            $table->dateTime('resuelto_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['estado', 'id'], 'neg_reportes_estado_id_index');
            $table->index(['solicitud_id'], 'neg_reportes_solicitud_id_index');
            $table->unique(['reportante_usuario_id', 'clave_abierta'], 'neg_reportes_reportante_usuario_id_clave_abierta_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}neg_reportes`
            ADD CONSTRAINT `{$p}neg_reportes_objeto_check` CHECK (`objeto` IN ('mensaje', 'conversacion')),
            ADD CONSTRAINT `{$p}neg_reportes_estado_check` CHECK (`estado` IN ('abierto', 'resuelto')),
            ADD CONSTRAINT `{$p}neg_reportes_reportante_rol_check` CHECK (`reportante_rol` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}neg_reportes_motivo_check` CHECK (`motivo` IN ('acoso_o_insultos', 'amenazas', 'contenido_sexual_o_violento', 'datos_de_terceros', 'estafa_o_pago_fuera', 'suplantacion', 'otro')),
            ADD CONSTRAINT `{$p}neg_reportes_resolucion_check` CHECK (`resolucion` IS NULL OR `resolucion` IN ('sin_lugar', 'advertencia', 'contenido_ocultado', 'cuenta_suspendida')),
            ADD CONSTRAINT `{$p}neg_reportes_objeto_mensaje_id_estado_resolucion_check` CHECK (((`objeto` = 'mensaje') = (`mensaje_id` IS NOT NULL)) AND ((`estado` = 'resuelto') = (`resolucion` IS NOT NULL)))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_reportes');
    }
};
