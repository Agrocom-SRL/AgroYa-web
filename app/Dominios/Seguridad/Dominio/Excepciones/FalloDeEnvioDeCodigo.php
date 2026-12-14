<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use RuntimeException;

/**
 * El proveedor externo rechazó el envío de un código. Lleva solo el canal, el estado HTTP y el código de error del
 * proveedor: nunca el código de un solo uso, el token ni el cuerpo de la petición.
 */
final class FalloDeEnvioDeCodigo extends RuntimeException
{
    public function __construct(
        public readonly CanalDeCodigo $canal,
        public readonly int $estadoHttp,
        public readonly ?int $codigoDelProveedor,
    ) {
        parent::__construct(sprintf(
            'Falló el envío del código por %s (HTTP %d, código del proveedor %s).',
            $canal->value,
            $estadoHttp,
            $codigoDelProveedor === null ? 'desconocido' : (string) $codigoDelProveedor,
        ));
    }
}
