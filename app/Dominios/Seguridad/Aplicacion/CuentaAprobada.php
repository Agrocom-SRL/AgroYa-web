<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Proveedores\Contratos\LecturaDeDatosPropiosDelProveedor;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\LecturaDeDatosPropiosDelCliente;

/**
 * Si un administrador ya aprobó la cuenta de app (ADR 0093): su ficha de cliente o de proveedor está `aprobado` o lo estuvo
 * alguna vez (`aprobado_en`). Hasta entonces la persona edita sus datos libremente; desde entonces, nombres, apellidos y
 * documento cambian solo por una solicitud que resuelve la oficina. Una sola fuente para «Mis datos» y «Datos personales».
 */
final class CuentaAprobada
{
    public function __construct(
        private readonly LecturaDeDatosPropiosDelCliente $clientes,
        private readonly LecturaDeDatosPropiosDelProveedor $proveedores,
    ) {}

    public function de(SecUser $cuenta): bool
    {
        $ficha = match ($cuenta->tipo_cuenta) {
            TipoCuenta::Cliente => $this->clientes->de($cuenta->id),
            TipoCuenta::Proveedor => $this->proveedores->de($cuenta->id),
            default => null,
        };

        return $ficha !== null && ($ficha->estado === 'aprobado' || $ficha->aprobadoEn !== null);
    }
}
