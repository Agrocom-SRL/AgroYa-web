<?php

namespace App\Dominios\Calificaciones\Dominio;

/** Lo que suman los puntos firmes de una cuenta en la ventana (ADR 0058, punto 7). */
enum NivelDeReincidencia: string
{
    case Ninguno = 'ninguno';
    case Aviso = 'aviso';
    /** Ya no se emite (ADR 0113); sigue en el contrato porque las apps lo leen. */
    case PrioridadBaja = 'prioridad_baja';
    /** El sistema propone suspender 14 días; la confirma un administrador. */
    case SuspensionPropuesta = 'suspension_propuesta';
    /** 9 o más puntos: revisión del administrador. */
    case Revision = 'revision';

    /** @param  array{aviso: int, prioridad_baja: int, suspension: int, revision: int}  $cortes */
    public static function deLosPuntos(int $puntos, array $cortes): self
    {
        return match (true) {
            $puntos >= $cortes['revision'] => self::Revision,
            $puntos >= $cortes['suspension'] => self::SuspensionPropuesta,
            $puntos >= $cortes['aviso'] => self::Aviso,
            default => self::Ninguno,
        };
    }
}
