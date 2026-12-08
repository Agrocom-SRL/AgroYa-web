<?php

namespace App\Dominios\Soporte\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/**
 * Captura adjunta a un ticket (`sop_adjuntos`): del ticket original (`mensaje_id` nulo) o de un
 * mensaje. La base guarda la ruta relativa en el disco privado (ADR 0050); nunca el nombre que
 * subió la persona. Solo se inserta.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int|null $mensaje_id
 * @property int $subido_por_usuario_id
 * @property string $archivo
 * @property string $mime
 * @property int $peso
 */
class AdjuntoDeTicket extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sop_adjuntos';

    /** @var list<string> */
    protected $fillable = ['ticket_id', 'mensaje_id', 'subido_por_usuario_id', 'archivo', 'mime', 'peso'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'mensaje_id' => 'integer',
            'subido_por_usuario_id' => 'integer',
            'peso' => 'integer',
        ];
    }
}
