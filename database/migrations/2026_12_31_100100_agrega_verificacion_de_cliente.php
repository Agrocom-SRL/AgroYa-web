<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verificación de identidad del cliente (ADR 0046, puntos 13 a 16; ADR 0060): la selfie y el documento del cliente viven en
 * `prv_documentos`, igual que los del proveedor. `prv_documentos` admite el sujeto `cliente` y el tipo `documento_identidad`
 * (carnet, licencia de conducir o pasaporte) y guarda cuándo se tomó la selfie con la cámara (`capturada_en`);
 * `sol_clientes` marca la cuenta cuya identidad comprobó la oficina en persona, con su autor y su motivo.
 */
return new class extends Migration
{
    private const array SUJETOS_ANTERIORES = ['proveedor', 'operador', 'auxiliar', 'dron'];

    private const array TIPOS_ANTERIORES = ['selfie', 'cedula_anverso', 'cedula_reverso', 'licencia_conducir', 'habilitacion_dron', 'seguro_responsabilidad', 'registro_dron', 'certificado_fumigacion', 'antecedentes', 'otro'];

    /** @var list<string> Los tipos de aviso vigentes antes de esta migración (CHECK de `ntf_notificaciones`). */
    private const array AVISOS_ANTERIORES = ['contrato_creado', 'orden_trabajo_creada', 'trabajo_cerrado', 'sujeto_aprobado', 'sujeto_rechazado', 'sujeto_suspendido', 'sujeto_rehabilitado', 'sujeto_dado_de_baja', 'sujeto_reenviado', 'documento_por_vencer', 'documento_vencido', 'proveedor_registrado', 'oferta_creada', 'oferta_vencida', 'oferta_retirada', 'solicitud_asignada', 'solicitud_reasignada', 'solicitud_sin_proveedor', 'proveedor_sancionado', 'solicitud_completada', 'calificacion_registrada', 'calificacion_reportada', 'reclamo_abierto', 'reclamo_resuelto', 'reclamo_apelado', 'cliente_con_aviso', 'publicacion_limitada', 'equipo_en_camino', 'solicitud_ejecutada', 'nueva_solicitud_abierta', 'oferta_recibida', 'solicitud_adjudicada', 'ejecucion_iniciada', 'solicitud_finalizada', 'mensaje_nuevo', 'avance_registrado', 'solicitud_expirada', 'solicitud_reabierta', 'precio_cambiado', 'precio_final_confirmado', 'solicitud_rescindida', 'ticket_creado', 'ticket_respondido', 'ticket_con_respuesta', 'trabajo_iniciado', 'reprogramacion_propuesta', 'reprogramacion_resuelta', 'rescision_mutua_propuesta', 'rescision_mutua_resuelta', 'inicio_vencido', 'penalizacion_resuelta', 'evidencia_recibida', 'reincidencia_aviso', 'restriccion_propuesta', 'restriccion_aplicada', 'restriccion_levantada'];

    public function up(): void
    {
        Schema::table('prv_documentos', function (Blueprint $table) {
            $table->dateTime('capturada_en')->nullable()->after('bytes');
        });

        Schema::table('sol_clientes', function (Blueprint $table) {
            $table->dateTime('verificada_por_oficina_en')->nullable();
            $table->unsignedBigInteger('verificada_por_oficina_por')->nullable();
            $table->string('verificada_por_oficina_motivo', 255)->nullable();
        });

        $this->reemplazarChecks([...self::SUJETOS_ANTERIORES, 'cliente'], [...self::TIPOS_ANTERIORES, 'documento_identidad'], [...self::AVISOS_ANTERIORES, 'verificacion_rechazada']);
    }

    public function down(): void
    {
        // Los documentos del cliente no caben en el esquema anterior: se retiran antes de volver a estrechar los CHECK.
        DB::table('prv_documentos')->where('sujeto_tipo', 'cliente')->delete();
        DB::table('prv_documentos')->where('tipo', 'documento_identidad')->delete();

        DB::table('ntf_notificaciones')->where('tipo', 'verificacion_rechazada')->delete();

        $this->reemplazarChecks(self::SUJETOS_ANTERIORES, self::TIPOS_ANTERIORES, self::AVISOS_ANTERIORES);

        Schema::table('sol_clientes', function (Blueprint $table) {
            $table->dropColumn(['verificada_por_oficina_en', 'verificada_por_oficina_por', 'verificada_por_oficina_motivo']);
        });

        Schema::table('prv_documentos', function (Blueprint $table) {
            $table->dropColumn('capturada_en');
        });
    }

    /**
     * @param  list<string>  $sujetos
     * @param  list<string>  $tipos
     * @param  list<string>  $avisos
     */
    private function reemplazarChecks(array $sujetos, array $tipos, array $avisos): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $lista = static fn (array $valores): string => implode(', ', array_map(static fn (string $valor): string => "'{$valor}'", $valores));

        DB::statement("ALTER TABLE `{$p}prv_documentos` DROP CONSTRAINT `{$p}prv_documentos_sujeto_tipo_check`, DROP CONSTRAINT `{$p}prv_documentos_tipo_check`");
        DB::statement("ALTER TABLE `{$p}prv_documentos` ADD CONSTRAINT `{$p}prv_documentos_sujeto_tipo_check` CHECK (`sujeto_tipo` IN ({$lista($sujetos)})), ADD CONSTRAINT `{$p}prv_documentos_tipo_check` CHECK (`tipo` IN ({$lista($tipos)}))");
        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` DROP CONSTRAINT `{$p}ntf_notificaciones_tipo_check`");
        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` ADD CONSTRAINT `{$p}ntf_notificaciones_tipo_check` CHECK (`tipo` IN ({$lista($avisos)}))");
    }
};
