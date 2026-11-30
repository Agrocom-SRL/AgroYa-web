<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Por qué el cliente declara urgente su solicitud (`negociacion-contrato.md`
 * §3.10). Opcional: la urgencia la declara el cliente y el servidor nunca la
 * deduce.
 */
enum MotivoUrgencia: string
{
    case Plaga = 'plaga';
    case Siembra = 'siembra';
    case Cosecha = 'cosecha';
    case Clima = 'clima';
    case Otro = 'otro';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $caso): string => $caso->value, self::cases());
    }
}
