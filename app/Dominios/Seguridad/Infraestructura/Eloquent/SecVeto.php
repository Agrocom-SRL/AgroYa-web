<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

final class SecVeto extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sec_vetos';

    protected $guarded = [];

    protected $casts = ['vetada_en' => 'datetime', 'vence_en' => 'datetime', 'retirado_en' => 'datetime'];
}
