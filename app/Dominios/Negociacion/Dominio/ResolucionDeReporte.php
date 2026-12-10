<?php

namespace App\Dominios\Negociacion\Dominio;

/**
 * Lo que decide soporte sobre un reporte del chat (ADR 0047, punto 17). Nada es automático: cada resolución lleva motivo y
 * autor. `contenido_ocultado` oculta el mensaje o la foto reportados; `advertencia` y `cuenta_suspendida` dejan constancia de
 * la decisión (la suspensión de la cuenta la aplica el administrador por su pantalla, no este caso de uso).
 */
enum ResolucionDeReporte: string
{
    case SinLugar = 'sin_lugar';
    case Advertencia = 'advertencia';
    case ContenidoOcultado = 'contenido_ocultado';
    case CuentaSuspendida = 'cuenta_suspendida';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(static fn (self $resolucion): string => $resolucion->value, self::cases());
    }
}
