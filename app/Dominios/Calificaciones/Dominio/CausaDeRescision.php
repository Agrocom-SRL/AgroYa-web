<?php

namespace App\Dominios\Calificaciones\Dominio;

/** La causa que quien rescinde declara (ADR 0058). El mutuo acuerdo no es una causa: es otro camino, sin penalización. */
enum CausaDeRescision: string
{
    case Propia = 'propia';
    case FuerzaMayor = 'fuerza_mayor';
    case IncumplimientoContraparte = 'incumplimiento_contraparte';
    /** La baja masiva de trabajos al pedir eliminar la cuenta (ADR 0047 y 0099 §D): nunca la declara la persona. */
    case BajaDeLaCuenta = 'baja_de_la_cuenta';

    /** Cuenta en el promedio pero no en los puntos hasta que un administrador la confirme (o, en `BajaDeLaCuenta`, hasta que la cuenta se conserva o se elimina). */
    public function esProvisional(): bool
    {
        return $this !== self::Propia;
    }

    /** Nunca firme de entrada, ni siquiera en el tramo de gracia: la decide el destino de la eliminación, no el tramo. */
    public function siempreProvisional(): bool
    {
        return $this === self::BajaDeLaCuenta;
    }
}
