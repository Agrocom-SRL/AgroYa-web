<?php

namespace Tests\Soporte;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Levanta el esquema REAL de unas migraciones en la SQLite en memoria de las
 * pruebas (sin llaves foráneas), para ejercitar los casos de uso contra las
 * tablas verdaderas y no contra dobles de la base.
 */
final class Esquema
{
    /**
     * Las tablas de penalizaciones, evidencias, resoluciones, restricciones y propuestas del trabajo (ADR 0058): las leen la reputación, el
     * cumplimiento, la compuerta `cuenta_restringida` y los avisos, así que toda prueba que negocia las necesita.
     *
     * @var list<string>
     */
    public const array PENALIZACIONES = [
        'create_sol_solicitudes_servicio_table',
        'create_cal_penalizaciones_table',
        'agrega_tramo_causa_y_puntos_a_cal_penalizaciones',
        'create_cal_penalizacion_resoluciones_table',
        'create_cal_penalizacion_evidencias_table',
        'create_cal_restricciones_table',
        'create_cal_restriccion_resoluciones_table',
        'create_cal_restriccion_apelaciones_table',
        ...self::PROPUESTAS,
    ];

    /**
     * Lo que lee el serializador de la solicitud y del servicio: el rango de inicio y las propuestas pendientes de reprogramación y de
     * rescisión mutua (ADR 0058). Va tras `create_sol_solicitudes_servicio_table`; `PENALIZACIONES` ya lo incluye.
     *
     * @var list<string>
     */
    public const array PROPUESTAS = [
        'agrega_inicio_y_rescision_a_sol_solicitudes_servicio',
        'create_sol_reprogramaciones_table',
        'create_sol_rescisiones_mutuas_table',
    ];

    /** @var array<string, object> */
    private static array $instancias = [];

    /** @param  list<string>  $nombres  sufijos de las migraciones (`create_sol_clientes_table`). */
    public static function migrar(array $nombres): void
    {
        Schema::disableForeignKeyConstraints();

        // `latitud`/`longitud` de `sol_terrenos` las escribe el modelo al guardar: toda prueba con terrenos las necesita.
        $nombres = array_merge(...array_map(
            fn (string $nombre): array => match ($nombre) {
                'create_sol_terrenos_table' => [$nombre, 'agrega_latitud_y_longitud_a_sol_terrenos'],
                // La factory de cuentas llena `contrasena_cambiada_en` (ADR 0083): toda prueba con cuentas la necesita.
                // Registrar o cambiar un celular o correo consulta las huellas vetadas (ADR 0116).
                'create_sec_usuarios_table' => [$nombre, 'agrega_contrasena_cambiada_en_a_sec_usuarios', 'crea_sec_contactos_referencia', 'crea_vetos_y_acciones_sobre_cuentas', 'create_sec_verificaciones_telefono_table', 'agrega_columnas_de_codigo_a_sec_verificaciones_telefono', 'agrega_correo_a_sec_verificaciones_telefono', 'create_sec_solicitudes_cambio_datos_table'],
                // Las preferencias de la negociación leen el interruptor de nuevas solicitudes de las preferencias de aviso (ADR 0072).
                'create_neg_preferencias_table' => [$nombre, 'create_ntf_preferencias_avisos_table', 'agrega_silencio_a_ntf_preferencias_avisos'],
                'create_ntf_preferencias_avisos_table' => [$nombre, 'agrega_silencio_a_ntf_preferencias_avisos'],
                // Los canales del aviso (sonido, vibración) de la app viven en la misma columna del tema (ADR 0099 punto 5 bis).
                'create_sec_usuario_preferencias_table' => [$nombre, 'agrega_canales_a_sec_usuario_preferencias'],
                // La marca de ampliación a otros departamentos (ADR 0099, B) y la disposición de los lotes las escribe y lee el modelo de la solicitud. Las fotos de avance (ADR 0104) las leen la ficha del panel y la retención.
                'create_sol_solicitudes_servicio_table' => [$nombre, 'agrega_amplia_a_otros_departamentos_a_sol_solicitudes_servicio', 'agrega_disposicion_lotes_a_sol_solicitudes_servicio', 'create_sol_solicitud_avances_table', 'agrega_detalle_hectareas_a_las_solicitudes'],
                // Cada archivo de `ver_documentos` (antes `prv_documentos`) es una versión del requisito (ADR 0073): el modelo lee y escribe sus columnas.
                'create_prv_documentos_table' => [$nombre, 'agrega_versiones_a_prv_documentos'],
                // La empresa de referencia opcional (ADR 0096, punto 3): el registro por celular la escribe siempre, declarada o no.
                'create_sol_clientes_table' => [$nombre, 'create_ntf_notificaciones_table', 'agrega_empresa_a_sol_clientes'],
                'create_prv_proveedores_table' => [$nombre, 'create_ntf_notificaciones_table', 'agrega_empresa_a_prv_proveedores', 'agrega_es_de_agrocom_a_prv_proveedores'],
                // La aceptación referencia la versión de `leg_versiones` que se aceptó (ADR 0099 punto 7): toda
                // prueba que crea una cuenta o acepta documentos legales necesita la columna, aunque no conozca el
                // módulo Legal (el contrato ya cae a `null`/config si `leg_versiones` no está migrada).
                'create_sec_aceptaciones_table' => [$nombre, 'agrega_version_legal_a_sec_aceptaciones'],
                // El dron ya no tiene número de serie, año ni ancho de pasada (ADR 0090): toda prueba con drones usa la tabla sin ellos.
                'create_flo_drones_table' => [$nombre, 'crea_respaldo_flo_drones', 'retira_serie_anio_y_ancho_de_flo_drones'],
                // Las fotos del dron no tienen tipo (ADR 0091): toda prueba con fotos de dron usa la tabla sin él.
                'create_flo_dron_fotos_table' => [$nombre, 'crea_respaldo_flo_dron_fotos', 'retira_tipo_de_flo_dron_fotos'],
                default => [$nombre],
            },
            $nombres,
        ));

        // Lo que lee el chat y la negociación (ADR 0047): el bloqueo entre las partes, los reportes y el mensaje oculto.
        $nombres = array_merge(...array_map(
            fn (string $nombre): array => match ($nombre) {
                'create_neg_ofertas_table' => [$nombre, 'create_neg_bloqueos_table', 'create_neg_solicitud_avisos_table', 'create_neg_reservas_table'],
                'create_neg_mensajes_table' => [$nombre, 'agrega_oculto_en_a_neg_mensajes', 'create_neg_reportes_table'],
                default => [$nombre],
            },
            $nombres,
        ));

        // Clientes y operadores son solo personas (ADR 0115): van al final porque tocan las dos tablas.
        if (array_intersect($nombres, ['create_sol_clientes_table', 'create_prv_proveedores_table']) !== []) {
            $nombres = [...$nombres, 'renombra_razon_social_a_nombre', 'elimina_los_datos_de_empresa_de_los_usuarios'];
        }

        foreach (array_unique($nombres) as $nombre) {
            $archivos = glob(database_path("migrations/*_{$nombre}.php")) ?: [];

            if (count($archivos) !== 1) {
                throw new RuntimeException("Se esperaba exactamente una migración {$nombre}.");
            }

            self::$instancias[$archivos[0]] ??= require $archivos[0];

            try {
                self::$instancias[$archivos[0]]->up();
            } catch (QueryException $excepcion) {
                // Una prueba que migra dos veces lo mismo (la tabla ya está, o la columna ya se agregó) no falla.
                if (! str_contains($excepcion->getMessage(), 'already exists') && ! str_contains($excepcion->getMessage(), 'duplicate column name')) {
                    throw $excepcion;
                }
            }
        }
    }
}
