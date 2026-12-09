<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los avisos de los tickets de soporte (ADR 0057): amplía los CHECK de
 * `ntf_notificaciones` con los tipos `ticket_creado`, `ticket_respondido` y
 * `ticket_con_respuesta` y con el recurso `ticket`. La tabla ya existe en las bases
 * desplegadas; las nuevas la crean con los valores incluidos (`create_ntf_notificaciones_table`).
 * Solo MariaDB: en SQLite de las pruebas no hay CHECK.
 */
return new class extends Migration
{
    private const TIPOS_NUEVOS = ['ticket_creado', 'ticket_respondido', 'ticket_con_respuesta'];

    public function up(): void
    {
        $this->reemplazar(
            recursos: ['ticket'],
            tipos: self::TIPOS_NUEVOS,
        );
    }

    public function down(): void
    {
        // Los avisos de tickets ya entregados impiden volver a la lista corta: se borran primero (avisos efímeros, no datos).
        DB::table('ntf_notificaciones')->whereIn('tipo', self::TIPOS_NUEVOS)->delete();
        $this->reemplazar(recursos: [], tipos: []);
    }

    /**
     * @param  list<string>  $recursos  recursos a agregar a la lista base.
     * @param  list<string>  $tipos  tipos a agregar a la lista base.
     */
    private function reemplazar(array $recursos, array $tipos): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $listaDeRecursos = $this->lista([...['contrato', 'orden_trabajo', 'trabajo', 'proveedor', 'operador', 'auxiliar', 'dron', 'documento', 'solicitud', 'reclamo', 'cliente'], ...$recursos]);
        $listaDeTipos = $this->lista([...['contrato_creado', 'orden_trabajo_creada', 'trabajo_cerrado', 'sujeto_aprobado', 'sujeto_rechazado', 'sujeto_suspendido', 'sujeto_rehabilitado', 'sujeto_dado_de_baja', 'sujeto_reenviado', 'documento_por_vencer', 'documento_vencido', 'proveedor_registrado', 'oferta_creada', 'oferta_vencida', 'oferta_retirada', 'solicitud_asignada', 'solicitud_reasignada', 'solicitud_sin_proveedor', 'proveedor_sancionado', 'solicitud_completada', 'calificacion_registrada', 'calificacion_reportada', 'reclamo_abierto', 'reclamo_resuelto', 'reclamo_apelado', 'cliente_con_aviso', 'publicacion_limitada', 'equipo_en_camino', 'solicitud_ejecutada', 'nueva_solicitud_abierta', 'oferta_recibida', 'solicitud_adjudicada', 'ejecucion_iniciada', 'solicitud_finalizada', 'mensaje_nuevo', 'avance_registrado', 'solicitud_expirada', 'solicitud_reabierta', 'precio_cambiado', 'precio_final_confirmado', 'solicitud_rescindida'], ...$tipos]);

        DB::statement(<<<SQL
            ALTER TABLE `{$p}ntf_notificaciones`
            DROP CONSTRAINT `{$p}ntf_notificaciones_recurso_tipo_check`,
            DROP CONSTRAINT `{$p}ntf_notificaciones_tipo_check`
        SQL);
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ntf_notificaciones`
            ADD CONSTRAINT `{$p}ntf_notificaciones_recurso_tipo_check` CHECK (`recurso_tipo` IN ({$listaDeRecursos})),
            ADD CONSTRAINT `{$p}ntf_notificaciones_tipo_check` CHECK (`tipo` IN ({$listaDeTipos}))
        SQL);
    }

    /** @param  list<string>  $valores */
    private function lista(array $valores): string
    {
        return implode(', ', array_map(static fn (string $valor): string => "'{$valor}'", $valores));
    }
};
