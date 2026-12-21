<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Verificacion\Dominio\TipoSujeto;

/**
 * El sujeto de verificación de identidad de una cuenta ya resuelto (ADR 0100, F-C), con lo mínimo de su ficha
 * (del módulo dueño, por contrato) que hace falta para responder `GET /api/verificacion` con la misma forma para
 * cliente, proveedor y operador: ver {@see ResolverCuentaDeVerificacion} y {@see EstadoDeVerificacion}.
 */
final readonly class CuentaDeVerificacion
{
    public function __construct(
        public TipoSujeto $sujeto,
        public int $sujetoId,
        /** Valor de `EstadoAprobacion` (`pendiente`, `aprobado`, `suspendido`, `rechazado`, `baja`). */
        public string $estado,
        /** Motivo crudo de la ficha (cualquier estado que no sea `aprobado` ni `pendiente`); `describir()` lo acota a `rechazado`. */
        public ?string $motivoEstado,
        public bool $verificadaPorOficina,
    ) {}
}
