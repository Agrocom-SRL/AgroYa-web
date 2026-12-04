<?php

declare(strict_types=1);

namespace App\Dominios\Compartido\Infraestructura\Eloquent;

/**
 * Nombres de los índices únicos que la aplicación reconoce en una violación
 * de unicidad, en un solo lugar (docs/base-de-datos/convencion.md).
 *
 * MariaDB nombra el índice en el mensaje («Duplicate entry … for key
 * '<índice>'»); SQLite, el motor de las pruebas, nombra la tabla y la
 * columna («UNIQUE constraint failed: <tabla>.<columna>…»). `violado()`
 * reconoce las dos formas. Si cambia el nombre de un índice en su migración,
 * cambia aquí y en ningún otro sitio.
 */
final class IndiceUnico
{
    public const SEC_USUARIOS_USERNAME = 'sec_usuarios_username_activo_unique';

    public const SEC_USUARIOS_EMAIL_TIPO_CUENTA = 'sec_usuarios_email_tipo_cuenta_activo_unique';

    public const SEC_USUARIOS_TELEFONO_TIPO_CUENTA = 'sec_usuarios_telefono_tipo_cuenta_activo_unique';

    public const SEC_USUARIOS_PERSONA_TIPO_CUENTA = 'sec_usuarios_persona_id_tipo_cuenta_activo_unique';

    public const SOL_CLIENTES_DOCUMENTO_FISCAL = 'sol_clientes_documento_fiscal_activo_unique';

    public const PRV_PROVEEDORES_DOCUMENTO_FISCAL = 'prv_proveedores_documento_fiscal_activo_unique';

    public const FLO_DRONES_NUMERO_SERIE = 'flo_drones_numero_serie_activo_unique';

    public const FLO_EQUIPOS_OPERADOR_ABIERTO = 'flo_equipos_operador_id_abierto_unique';

    public const FLO_EQUIPOS_DRON_ABIERTO = 'flo_equipos_dron_id_abierto_unique';

    public const MAN_BATERIAS_IDENTIFICADOR = 'man_baterias_identificador_activo_unique';

    public const MAN_DRONES_IDENTIFICADOR_DRON = 'man_drones_identificador_dron_activo_unique';

    public const OPE_DRONES_IDENTIFICADOR = 'ope_drones_identificador_activo_unique';

    public const PER_EQUIPOS_TRABAJO_CODIGO = 'per_equipos_trabajo_codigo_activo_unique';

    /**
     * Cómo aparece cada índice en el mensaje de SQLite: `<tabla>.<columna>`
     * de su primera columna (la columna generada empieza con el nombre de la
     * columna base, así que el prefijo basta).
     *
     * @var array<string, string>
     */
    private const EN_SQLITE = [
        self::SEC_USUARIOS_USERNAME => 'sec_usuarios.username',
        self::SEC_USUARIOS_EMAIL_TIPO_CUENTA => 'sec_usuarios.email',
        self::SEC_USUARIOS_TELEFONO_TIPO_CUENTA => 'sec_usuarios.telefono',
        self::SEC_USUARIOS_PERSONA_TIPO_CUENTA => 'sec_usuarios.persona_id',
        self::SOL_CLIENTES_DOCUMENTO_FISCAL => 'sol_clientes.documento_fiscal',
        self::PRV_PROVEEDORES_DOCUMENTO_FISCAL => 'prv_proveedores.documento_fiscal',
        self::FLO_DRONES_NUMERO_SERIE => 'flo_drones.numero_serie',
        self::FLO_EQUIPOS_OPERADOR_ABIERTO => 'flo_equipos.operador_id_abierto',
        self::FLO_EQUIPOS_DRON_ABIERTO => 'flo_equipos.dron_id_abierto',
        self::MAN_BATERIAS_IDENTIFICADOR => 'man_baterias.identificador',
        self::MAN_DRONES_IDENTIFICADOR_DRON => 'man_drones.identificador_dron',
        self::OPE_DRONES_IDENTIFICADOR => 'ope_drones.identificador',
        self::PER_EQUIPOS_TRABAJO_CODIGO => 'per_equipos_trabajo.codigo',
    ];

    /** ¿El mensaje de la violación de unicidad corresponde a este índice? */
    public static function violado(string $mensaje, string $indice): bool
    {
        return str_contains($mensaje, $indice)
            || (isset(self::EN_SQLITE[$indice]) && str_contains($mensaje, self::EN_SQLITE[$indice]));
    }

    /** @return list<string> Todos los índices que la aplicación reconoce. */
    public static function todos(): array
    {
        return array_keys(self::EN_SQLITE);
    }
}
