<?php

namespace App\Dominios\Soporte\Dominio;

/** Lo que se ofrece en el formulario público (ADR 0112) y la categoría existente con la que queda el ticket. */
enum TipoDeMensajeWeb: string
{
    case Consulta = 'consulta';
    case ProblemaApp = 'problema_app';
    case Queja = 'queja';
    case EliminarCuenta = 'eliminar_cuenta';
    case Otro = 'otro';

    public function categoria(): CategoriaTicket
    {
        return match ($this) {
            self::Consulta, self::EliminarCuenta, self::Otro => CategoriaTicket::Consulta,
            self::ProblemaApp => CategoriaTicket::ProblemaTecnico,
            self::Queja => CategoriaTicket::Queja,
        };
    }
}
