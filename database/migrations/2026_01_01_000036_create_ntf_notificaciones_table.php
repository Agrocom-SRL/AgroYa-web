<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ntf_notificaciones` — módulo NTF. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ntf_notificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tipo', 40);
            $table->string('clave_evento', 120);
            $table->json('parametros')->nullable();
            $table->string('recurso_tipo', 30);
            $table->unsignedBigInteger('recurso_id');
            $table->dateTime('leida_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['usuario_id', 'clave_evento'], 'ntf_notificaciones_usuario_id_clave_evento_unique');
            $table->index(['usuario_id', 'leida_en', 'created_at'], 'ntf_notificaciones_usuario_id_leida_en_created_at_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ntf_notificaciones`
            ADD CONSTRAINT `{$p}ntf_notificaciones_recurso_tipo_check` CHECK ((`recurso_tipo` IN ('contrato', 'orden_trabajo', 'trabajo', 'proveedor', 'operador', 'auxiliar', 'dron', 'documento', 'solicitud', 'reclamo', 'cliente', 'ticket', 'solicitud_cambio_datos'))),
            ADD CONSTRAINT `{$p}ntf_notificaciones_tipo_check` CHECK (`tipo` IN ('contrato_creado', 'orden_trabajo_creada', 'trabajo_cerrado', 'sujeto_aprobado', 'sujeto_rechazado', 'sujeto_suspendido', 'sujeto_rehabilitado', 'sujeto_dado_de_baja', 'sujeto_reenviado', 'documento_por_vencer', 'documento_vencido', 'proveedor_registrado', 'oferta_creada', 'oferta_vencida', 'oferta_retirada', 'solicitud_asignada', 'solicitud_reasignada', 'solicitud_sin_proveedor', 'proveedor_sancionado', 'solicitud_completada', 'calificacion_registrada', 'calificacion_reportada', 'reclamo_abierto', 'reclamo_resuelto', 'reclamo_apelado', 'cliente_con_aviso', 'publicacion_limitada', 'equipo_en_camino', 'solicitud_ejecutada', 'nueva_solicitud_abierta', 'oferta_recibida', 'solicitud_adjudicada', 'ejecucion_iniciada', 'solicitud_finalizada', 'mensaje_nuevo', 'avance_registrado', 'solicitud_expirada', 'solicitud_reabierta', 'precio_cambiado', 'solicitud_editada', 'precio_final_confirmado', 'solicitud_rescindida', 'solicitud_republicada', 'ticket_creado', 'ticket_respondido', 'ticket_con_respuesta', 'trabajo_iniciado', 'reprogramacion_propuesta', 'reprogramacion_resuelta', 'rescision_mutua_propuesta', 'rescision_mutua_resuelta', 'inicio_vencido', 'penalizacion_resuelta', 'evidencia_recibida', 'reincidencia_aviso', 'restriccion_propuesta', 'restriccion_aplicada', 'restriccion_levantada', 'verificacion_rechazada', 'oferta_rechazada', 'oferta_retirada_por_autor', 'solicitud_cancelada', 'oferta_no_adjudicada', 'cuenta_en_espera', 'cuenta_fuera_de_espera', 'documentos_pendientes', 'dron_principal_cambiado', 'cambio_de_datos_aprobado', 'cambio_de_datos_rechazado', 'reclamo_respondido', 'reporte_revisado', 'cliente_registrado', 'documentos_por_revisar', 'dron_por_revisar', 'cambio_de_datos_solicitado', 'reclamo_con_respuesta', 'reporte_del_chat_abierto', 'ticket_reabierto', 'mensaje_del_administrador', 'eliminacion_fallida', 'operador_no_disponible'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_notificaciones');
    }
};
