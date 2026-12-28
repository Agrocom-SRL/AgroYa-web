<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Solicitudes\Contratos\DatosPropiosDelCliente;
use App\Dominios\Solicitudes\Contratos\LecturaDeDatosPropiosDelCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;

/** Implementación Eloquent de {@see LecturaDeDatosPropiosDelCliente}. */
final class LecturaDeDatosPropiosDelClienteEloquent implements LecturaDeDatosPropiosDelCliente
{
    public function __construct(private readonly VerificacionDocumental $verificacion, private readonly RestriccionesDeCuenta $restricciones) {}

    public function de(int $usuarioId): ?DatosPropiosDelCliente
    {
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->first();

        if ($cliente === null) {
            return null;
        }

        $faltantes = $this->verificacion->faltantes('cliente', $cliente->id);
        $porSubir = $this->verificacion->sinSubir('cliente', $cliente->id);

        return new DatosPropiosDelCliente(
            tipo: $cliente->tipo->value,
            razonSocial: $cliente->razon_social,
            empresa: $cliente->empresa,
            documentoFiscal: $cliente->documento_fiscal,
            estado: $cliente->estado->value,
            // El motivo solo se entrega cuando explica un rechazo, un bloqueo o una baja; en `pendiente` y `aprobado` no aplica.
            motivoEstado: $cliente->estado === EstadoAprobacion::Aprobado || $cliente->estado === EstadoAprobacion::Pendiente ? null : $cliente->motivo_estado,
            aprobadoEn: $cliente->aprobado_en?->toIso8601String(),
            documentosFaltantes: $faltantes,
            documentosPorSubir: $porSubir,
            verificadaPorOficina: $cliente->verificada_por_oficina_en !== null && $faltantes !== [],
            enEsperaDesde: $cliente->en_espera_desde?->toIso8601String(),
            enEsperaMotivo: $cliente->en_espera_desde === null ? null : $cliente->en_espera_motivo,
            puedePublicar: $cliente->estado === EstadoAprobacion::Aprobado
                && $cliente->en_espera_desde === null
                && $cliente->publicacion_limitada_en === null
                && $this->restricciones->restriccionVigente($cliente->usuario_id) === null,
            requisitos: $this->verificacion->requisitosDe('cliente', $cliente->id),
        );
    }
}
