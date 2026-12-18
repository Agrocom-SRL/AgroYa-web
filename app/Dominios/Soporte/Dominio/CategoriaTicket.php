<?php

namespace App\Dominios\Soporte\Dominio;

/**
 * Lo que la persona quiere decirle a soporte (ADR 0057). `reclamo` ya no se acepta en un ticket nuevo: el reclamo sobre un
 * trabajo se abre con «Reportar un problema» del trabajo (ADR 0033). Se conserva para leer y mostrar los tickets ya guardados.
 */
enum CategoriaTicket: string
{
    case Reclamo = 'reclamo';
    case Queja = 'queja';
    case Sugerencia = 'sugerencia';
    case Consulta = 'consulta';
    case ProblemaTecnico = 'problema_tecnico';

    /** ¿Se puede abrir un ticket nuevo con esta categoría? */
    public function admiteTicketsNuevos(): bool
    {
        return $this !== self::Reclamo;
    }

    /**
     * Las categorías de un ticket nuevo, en el orden en que se ofrecen.
     *
     * @return list<self>
     */
    public static function vigentes(): array
    {
        return [self::Consulta, self::ProblemaTecnico, self::Queja, self::Sugerencia];
    }
}
