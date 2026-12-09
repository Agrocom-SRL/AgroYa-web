<?php

namespace App\Dominios\Calificaciones\Dominio;

/** La causa que quien rescinde declara (ADR 0058). El mutuo acuerdo no es una causa: es otro camino, sin penalización. */
enum CausaDeRescision: string
{
    case Propia = 'propia';
    case FuerzaMayor = 'fuerza_mayor';
    case IncumplimientoContraparte = 'incumplimiento_contraparte';

    /** Cuenta en el promedio pero no en los puntos hasta que un administrador la confirme. */
    public function esProvisional(): bool
    {
        return $this !== self::Propia;
    }
}
