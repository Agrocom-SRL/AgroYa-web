<?php

namespace App\Dominios\Calificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/**
 * Apelación de quien fue restringido (`cal_restriccion_apelaciones`, ADR 0058), una por restricción.
 */
class RestriccionApelacion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'cal_restriccion_apelaciones';

    /** @var list<string> */
    protected $fillable = ['restriccion_id', 'autor_usuario_id', 'texto'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['restriccion_id' => 'integer', 'autor_usuario_id' => 'integer'];
    }
}
