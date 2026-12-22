<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Cómo están dispuestos los lotes que se van a fumigar: todo junto (`continuos`), en lotes separados
 * pero cercanos (`separados`) o en lotes distantes entre sí (`distantes`). Lo declara el cliente y el
 * operador lo usa para cotizar; opcional, nunca obligatorio (las apps viejas no lo mandan).
 */
enum DisposicionLotes: string
{
    case Continuos = 'continuos';
    case Separados = 'separados';
    case Distantes = 'distantes';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $caso): string => $caso->value, self::cases());
    }
}
