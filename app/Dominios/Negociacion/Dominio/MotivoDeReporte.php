<?php

namespace App\Dominios\Negociacion\Dominio;

/** Catálogo cerrado de motivos para reportar algo del chat (ADR 0047, punto 15). */
enum MotivoDeReporte: string
{
    case AcosoOInsultos = 'acoso_o_insultos';
    case Amenazas = 'amenazas';
    case ContenidoSexualOViolento = 'contenido_sexual_o_violento';
    case DatosDeTerceros = 'datos_de_terceros';
    case EstafaOPagoFuera = 'estafa_o_pago_fuera';
    case Suplantacion = 'suplantacion';
    case Otro = 'otro';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(static fn (self $motivo): string => $motivo->value, self::cases());
    }
}
