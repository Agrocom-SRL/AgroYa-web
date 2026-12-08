<?php

namespace App\Dominios\Calificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/**
 * Lo que un administrador decide sobre una penalización provisional (`cal_penalizacion_resoluciones`, ADR 0057): `exonerada`, `confirmada` o `trasladada`. Registro propio del administrador.
 */
class PenalizacionResolucion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'cal_penalizacion_resoluciones';

    /** @var list<string> */
    protected $fillable = ['penalizacion_id', 'decision', 'motivo', 'autor_usuario_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['penalizacion_id' => 'integer', 'autor_usuario_id' => 'integer'];
    }
}
