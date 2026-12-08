<?php

namespace App\Dominios\Calificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Support\Carbon;

/**
 * Decisión del administrador sobre una restricción propuesta (`cal_restriccion_resoluciones`, ADR 0057): `confirmada` (con `desde` y `hasta`), `rechazada` o `levantada`. La última manda.
 *
 * @property int $id
 * @property int $restriccion_id
 * @property string $decision
 * @property Carbon|null $desde
 * @property Carbon|null $hasta
 * @property string $motivo
 * @property int $autor_usuario_id
 * @property Carbon $created_at
 */
class RestriccionResolucion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'cal_restriccion_resoluciones';

    /** @var list<string> */
    protected $fillable = ['restriccion_id', 'decision', 'desde', 'hasta', 'motivo', 'autor_usuario_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['restriccion_id' => 'integer', 'autor_usuario_id' => 'integer', 'desde' => 'datetime', 'hasta' => 'datetime'];
    }
}
