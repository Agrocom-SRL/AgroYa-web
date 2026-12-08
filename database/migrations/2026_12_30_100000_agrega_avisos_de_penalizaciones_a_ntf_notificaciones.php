<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR 0058: los avisos de la campana de la rescisión escalonada. Solo amplía el CHECK del tipo en MariaDB
 * (las pruebas corren en SQLite, que no lo crea).
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array ANTERIORES = ['contrato_creado', 'orden_trabajo_creada', 'trabajo_cerrado', 'sujeto_aprobado', 'sujeto_rechazado', 'sujeto_suspendido', 'sujeto_rehabilitado', 'sujeto_dado_de_baja', 'sujeto_reenviado', 'documento_por_vencer', 'documento_vencido', 'proveedor_registrado', 'oferta_creada', 'oferta_vencida', 'oferta_retirada', 'solicitud_asignada', 'solicitud_reasignada', 'solicitud_sin_proveedor', 'proveedor_sancionado', 'solicitud_completada', 'calificacion_registrada', 'calificacion_reportada', 'reclamo_abierto', 'reclamo_resuelto', 'reclamo_apelado', 'cliente_con_aviso', 'publicacion_limitada', 'equipo_en_camino', 'solicitud_ejecutada', 'nueva_solicitud_abierta', 'oferta_recibida', 'solicitud_adjudicada', 'ejecucion_iniciada', 'solicitud_finalizada', 'mensaje_nuevo', 'avance_registrado', 'solicitud_expirada', 'solicitud_reabierta', 'precio_cambiado', 'precio_final_confirmado', 'solicitud_rescindida', 'ticket_creado', 'ticket_respondido', 'ticket_con_respuesta'];

    /** @var list<string> */
    private const array NUEVOS = ['trabajo_iniciado', 'reprogramacion_propuesta', 'reprogramacion_resuelta', 'rescision_mutua_propuesta', 'rescision_mutua_resuelta', 'inicio_vencido', 'penalizacion_resuelta', 'evidencia_recibida', 'reincidencia_aviso', 'restriccion_propuesta', 'restriccion_aplicada', 'restriccion_levantada'];

    public function up(): void
    {
        $this->reemplazar([...self::ANTERIORES, ...self::NUEVOS]);
    }

    public function down(): void
    {
        $this->reemplazar(self::ANTERIORES);
    }

    /** @param  list<string>  $tipos */
    private function reemplazar(array $tipos): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $lista = implode(', ', array_map(fn (string $tipo): string => "'{$tipo}'", $tipos));
        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` DROP CONSTRAINT `{$p}ntf_notificaciones_tipo_check`");
        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` ADD CONSTRAINT `{$p}ntf_notificaciones_tipo_check` CHECK (`tipo` IN ({$lista}))");
    }
};
