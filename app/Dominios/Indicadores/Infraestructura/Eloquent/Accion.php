<?php

namespace App\Dominios\Indicadores\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/** Lo que un administrador hizo sobre una cuenta: quién, cuándo, con qué motivo o texto. */
final class Accion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'ind_acciones';

    protected $guarded = [];

    protected $casts = ['hasta' => 'datetime', 'cumplida_en' => 'datetime', 'suspendio' => 'boolean', 'created_at' => 'datetime'];
}
