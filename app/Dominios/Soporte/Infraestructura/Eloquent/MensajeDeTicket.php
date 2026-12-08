<?php

namespace App\Dominios\Soporte\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Support\Carbon;

/**
 * Mensaje del hilo de un ticket (`sop_mensajes`): de la persona (`cliente` o `proveedor`) o de
 * soporte. Solo se inserta; nunca se edita.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $autor_usuario_id
 * @property string $autor_rol `cliente`, `proveedor` o `soporte`.
 * @property string $texto
 * @property Carbon $created_at
 */
class MensajeDeTicket extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sop_mensajes';

    /** @var list<string> */
    protected $fillable = ['ticket_id', 'autor_usuario_id', 'autor_rol', 'texto'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'autor_usuario_id' => 'integer',
        ];
    }
}
