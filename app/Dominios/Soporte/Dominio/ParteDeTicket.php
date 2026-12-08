<?php

namespace App\Dominios\Soporte\Dominio;

/** Quién escribe un ticket desde una app: el cliente o el proveedor (la cuenta de panel es `soporte`). */
enum ParteDeTicket: string
{
    case Cliente = 'cliente';
    case Proveedor = 'proveedor';

    /** La app de la que sale: la del cliente o la del operador (el proveedor la usa en el flavor `operador`). */
    public function app(): string
    {
        return $this === self::Cliente ? 'cliente' : 'operador';
    }
}
