<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Integridad que vive en la base (docs/gestion/auditoria-calidad.md, lote L4):
 *
 * - Bitácora por trigger (invariante 9) en las tablas de registros del lote que no
 *   pasan por `RegistraBitacora`, de modo que ni un `UPDATE` por SQL directo queda
 *   sin rastro. El actor es `updated_by` o, si no, `created_by` de la fila (si la
 *   cuenta existe). Se excluyen el ruido de plataforma y las columnas sensibles.
 * - `ope_sesiones`: una sesión validada no se reescribe ni se borra (invariante 2).
 *   Solo admite la marca `anulada_en` y el borrado lógico; lo demás responde
 *   SQLSTATE 55000.
 *
 * MariaDB no deja que un trigger recorra `NEW` como un registro genérico: cada
 * trigger nombra sus columnas. Una migración que agregue una columna a una de
 * estas tablas vuelve a crear su trigger con la lista nueva.
 *
 * Crear triggers exige el privilegio TRIGGER y, si el servidor tiene el binlog
 * activo, `log_bin_trust_function_creators = 1` (docs/seguridad/despliegue.md).
 */
return new class extends Migration
{
    /** @var array<string, list<string>> tabla => columnas que entran a antes/despues */
    private const BITACORA = [
        'ope_condiciones' => ['id', 'uuid_cliente', 'trabajo_id', 'sesion_id', 'momento', 'viento_kmh', 'temperatura_c', 'humedad_pct', 'autorizado', 'observacion_agronomo', 'firma_observacion', 'deleted_at'],
        'ope_evidencias' => ['id', 'uuid_cliente', 'tipo', 'archivo_url', 'hash', 'subido_por', 'fecha', 'deleted_at'],
        'ope_evidencias_equipo' => ['id', 'uuid_cliente', 'trabajo_id', 'horas_vuelo_dron', 'foto_control_id', 'foto_ciclo_bateria_balanceo_id', 'foto_dron_limpio_id', 'deleted_at'],
        'ope_incidencias' => ['id', 'uuid_cliente', 'sesion_id', 'tipo', 'descripcion', 'hora', 'evidencia_foto_id', 'deleted_at'],
        'ope_pausas' => ['id', 'sesion_id', 'causa', 'inicio', 'fin', 'duracion_minutos', 'deleted_at'],
        'ope_recargas' => ['id', 'uuid_cliente', 'sesion_id', 'secuencia', 'litros_caldo', 'bateria_saliente_id', 'temperatura_bateria_c', 'alerta_temperatura', 'motivo_retraso_caldo', 'hora_retraso', 'litros_combustible_generador', 'hora', 'deleted_at'],
        'ope_recepciones_caldo' => ['id', 'uuid_cliente', 'trabajo_id', 'litros', 'entregado_por', 'hora', 'deleted_at'],
        'ope_reportes_tecnicos' => ['id', 'trabajo_id', 'hora_inicio', 'hora_fin', 'pdf_path', 'generado_en', 'deleted_at'],
    ];

    /** Columnas de `ope_sesiones` que una sesión validada ya no cambia. */
    private const SESION_INMUTABLE = ['id', 'uuid_cliente', 'trabajo_id', 'secuencia', 'operador_id', 'auxiliar_id', 'hectareas_declaradas', 'estado', 'inicio', 'fin', 'motivo_cierre', 'cierre_uuid_cliente', 'validado_por', 'fecha_validacion', 'litros_consumidos', 'dron_id', 'hectarea_inicial_acumulada', 'captura_rc_id', 'created_by', 'created_at'];

    public function up(): void
    {
        // Las pruebas levantan el esquema en SQLite, que no tiene estos triggers.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();

        foreach (self::BITACORA as $tabla => $columnas) {
            $actor = "(SELECT u.id FROM `{$p}sec_usuarios` u WHERE u.id = COALESCE(NEW.updated_by, NEW.created_by))";
            $objeto = implode(', ', array_map(fn (string $c): string => "'{$c}', NEW.`{$c}`", $columnas));

            DB::unprepared(<<<SQL
                CREATE TRIGGER `{$p}{$tabla}_bitacora_alta` AFTER INSERT ON `{$p}{$tabla}` FOR EACH ROW
                INSERT INTO `{$p}plt_bitacoras` (usuario_id, tabla, registro_id, accion, antes, despues, created_at)
                VALUES ({$actor}, '{$tabla}', NEW.id, 'creado', NULL, JSON_OBJECT({$objeto}), NOW())
            SQL);

            $diferencias = implode("\n", array_map(fn (string $c): string => "    IF NOT (OLD.`{$c}` <=> NEW.`{$c}`) THEN SET v_antes = JSON_SET(v_antes, '$.{$c}', OLD.`{$c}`), v_despues = JSON_SET(v_despues, '$.{$c}', NEW.`{$c}`); END IF;", $columnas));

            DB::unprepared(<<<SQL
                CREATE TRIGGER `{$p}{$tabla}_bitacora_cambio` AFTER UPDATE ON `{$p}{$tabla}` FOR EACH ROW
                BEGIN
                    DECLARE v_antes LONGTEXT DEFAULT JSON_OBJECT();
                    DECLARE v_despues LONGTEXT DEFAULT JSON_OBJECT();
                {$diferencias}
                    IF JSON_LENGTH(v_despues) > 0 THEN
                        IF OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL THEN
                            INSERT INTO `{$p}plt_bitacoras` (usuario_id, tabla, registro_id, accion, antes, despues, created_at)
                            VALUES ({$actor}, '{$tabla}', NEW.id, 'eliminado', JSON_OBJECT('deleted_at', NULL), JSON_OBJECT('deleted_at', NEW.deleted_at), NOW());
                        ELSE
                            INSERT INTO `{$p}plt_bitacoras` (usuario_id, tabla, registro_id, accion, antes, despues, created_at)
                            VALUES ({$actor}, '{$tabla}', NEW.id, 'actualizado', v_antes, v_despues, NOW());
                        END IF;
                    END IF;
                END
            SQL);
        }

        $cambio = implode(' OR ', array_map(fn (string $c): string => "NOT (OLD.`{$c}` <=> NEW.`{$c}`)", self::SESION_INMUTABLE));

        DB::unprepared(<<<SQL
            CREATE TRIGGER `{$p}ope_sesiones_inmutable_cambio` BEFORE UPDATE ON `{$p}ope_sesiones` FOR EACH ROW
            BEGIN
                DECLARE v_mensaje VARCHAR(128);
                IF OLD.estado = 'validado' AND ({$cambio}) THEN
                    SET v_mensaje = CONCAT('La sesión ', OLD.id, ' ya está validada: una corrección es un registro nuevo');
                    SIGNAL SQLSTATE '55000' SET MESSAGE_TEXT = v_mensaje;
                END IF;
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER `{$p}ope_sesiones_inmutable_borrado` BEFORE DELETE ON `{$p}ope_sesiones` FOR EACH ROW
            BEGIN
                DECLARE v_mensaje VARCHAR(128);
                IF OLD.estado = 'validado' THEN
                    SET v_mensaje = CONCAT('La sesión ', OLD.id, ' ya está validada y no se borra');
                    SIGNAL SQLSTATE '55000' SET MESSAGE_TEXT = v_mensaje;
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();

        DB::unprepared("DROP TRIGGER IF EXISTS `{$p}ope_sesiones_inmutable_borrado`");
        DB::unprepared("DROP TRIGGER IF EXISTS `{$p}ope_sesiones_inmutable_cambio`");
        foreach (array_reverse(array_keys(self::BITACORA)) as $tabla) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$p}{$tabla}_bitacora_cambio`");
            DB::unprepared("DROP TRIGGER IF EXISTS `{$p}{$tabla}_bitacora_alta`");
        }
    }
};
