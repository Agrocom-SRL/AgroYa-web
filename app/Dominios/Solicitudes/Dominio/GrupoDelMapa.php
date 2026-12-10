<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Los cuatro grupos de estado del mapa del panel: cada marcador es de un grupo y el filtro enciende o apaga grupos
 * completos. El borrador no entra a ningún grupo (no se publicó, no está en el mapa).
 */
enum GrupoDelMapa: string
{
    case Solicitudes = 'solicitudes';
    case EnProceso = 'en_proceso';
    case Terminados = 'terminados';
    case Canceladas = 'canceladas';

    /**
     * Estados que cubre el grupo.
     *
     * @return list<EstadoSolicitud>
     */
    public function estados(): array
    {
        return match ($this) {
            self::Solicitudes => [EstadoSolicitud::Abierta, EstadoSolicitud::ConOfertas],
            self::EnProceso => [EstadoSolicitud::Adjudicada, EstadoSolicitud::EnEjecucion, EstadoSolicitud::EnReclamo],
            self::Terminados => [EstadoSolicitud::Finalizada, EstadoSolicitud::Calificada],
            self::Canceladas => [EstadoSolicitud::Cancelada],
        };
    }

    /** El grupo de un estado, o `null` si no se muestra (el borrador). */
    public static function deEstado(EstadoSolicitud $estado): ?self
    {
        foreach (self::cases() as $grupo) {
            if (in_array($estado, $grupo->estados(), true)) {
                return $grupo;
            }
        }

        return null;
    }

    /**
     * Los grupos encendidos cuando el filtro no dice nada: las canceladas quedan apagadas.
     *
     * @return list<self>
     */
    public static function porDefecto(): array
    {
        return [self::Solicitudes, self::EnProceso, self::Terminados];
    }
}
