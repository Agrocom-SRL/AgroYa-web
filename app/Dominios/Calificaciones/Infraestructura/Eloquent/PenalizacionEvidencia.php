<?php

namespace App\Dominios\Calificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/**
 * Evidencia que sube quien rescindió por fuerza mayor o incumplimiento (`cal_penalizacion_evidencias`, ADR 0057). Solo la ve el administrador.
 */
class PenalizacionEvidencia extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'cal_penalizacion_evidencias';

    /** @var list<string> */
    protected $fillable = ['penalizacion_id', 'autor_usuario_id', 'texto'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['penalizacion_id' => 'integer', 'autor_usuario_id' => 'integer'];
    }
}
