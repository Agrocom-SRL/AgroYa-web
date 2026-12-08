<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Proveedores\Contratos\VerificacionDocumental;
use App\Dominios\Solicitudes\Contratos\DatosPropiosDelCliente;
use App\Dominios\Solicitudes\Contratos\LecturaDeDatosPropiosDelCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

/** Implementación Eloquent de {@see LecturaDeDatosPropiosDelCliente}. */
final class LecturaDeDatosPropiosDelClienteEloquent implements LecturaDeDatosPropiosDelCliente
{
    public function __construct(private readonly VerificacionDocumental $verificacion) {}

    public function de(int $usuarioId): ?DatosPropiosDelCliente
    {
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->first();

        if ($cliente === null) {
            return null;
        }

        $faltantes = $this->verificacion->faltantes('cliente', $cliente->id);

        return new DatosPropiosDelCliente(
            tipo: $cliente->tipo->value,
            razonSocial: $cliente->razon_social,
            documentoFiscal: $cliente->documento_fiscal,
            estado: $cliente->estado->value,
            // El motivo solo se entrega cuando explica un rechazo, un bloqueo o una baja; en `pendiente` y `aprobado` no aplica.
            motivoEstado: $cliente->estado === EstadoAprobacion::Aprobado || $cliente->estado === EstadoAprobacion::Pendiente ? null : $cliente->motivo_estado,
            aprobadoEn: $cliente->aprobado_en?->toIso8601String(),
            documentosFaltantes: $faltantes,
            verificadaPorOficina: $cliente->verificada_por_oficina_en !== null && $faltantes !== [],
        );
    }
}
