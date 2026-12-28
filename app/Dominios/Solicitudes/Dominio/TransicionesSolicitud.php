<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Tabla de transiciones permitidas de la solicitud de servicio (invariante 7
 * de CLAUDE.md; `negociacion-contrato.md` §1): nunca un `estado = ...` suelto en
 * un controlador. Pura, sin Eloquent ni base. Las guardas (precio, equipo apto,
 * plazos) las aplica el caso de uso que pide la transición. `adjudicada` y `en_ejecucion`
 * se cierran por la rescisión (`cancelada`, ADR 0052) o porque el operador marca
 * «Trabajo terminado» (`finalizada`, ADR 0102).
 */
final class TransicionesSolicitud
{
    /** @var array<string, list<EstadoSolicitud>> */
    private const array PERMITIDAS = [
        'borrador' => [EstadoSolicitud::Abierta, EstadoSolicitud::Cancelada],
        'abierta' => [EstadoSolicitud::ConOfertas, EstadoSolicitud::Adjudicada, EstadoSolicitud::Cancelada],
        'con_ofertas' => [EstadoSolicitud::Abierta, EstadoSolicitud::Adjudicada, EstadoSolicitud::Cancelada],
        'adjudicada' => [EstadoSolicitud::EnEjecucion, EstadoSolicitud::Abierta, EstadoSolicitud::Cancelada, EstadoSolicitud::Finalizada],
        'en_ejecucion' => [EstadoSolicitud::Finalizada, EstadoSolicitud::Cancelada],
        'finalizada' => [EstadoSolicitud::Calificada, EstadoSolicitud::EnReclamo],
        'calificada' => [EstadoSolicitud::EnReclamo],
        'en_reclamo' => [EstadoSolicitud::Finalizada, EstadoSolicitud::Calificada, EstadoSolicitud::Cancelada],
        'cancelada' => [],
    ];

    public static function permitida(EstadoSolicitud $desde, EstadoSolicitud $hacia): bool
    {
        return in_array($hacia, self::PERMITIDAS[$desde->value], true);
    }

    /**
     * Estados a los que puede pasar una solicitud, en el orden de la tabla.
     *
     * @return list<EstadoSolicitud>
     */
    public static function destinosDesde(EstadoSolicitud $desde): array
    {
        return self::PERMITIDAS[$desde->value];
    }
}
