<?php

namespace App\Dominios\Soporte\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use Illuminate\Support\Carbon;

/**
 * Fila del historial de un ticket (`sop_ticket_cambios_estado`): solo se inserta.
 *
 * @property int $id
 * @property int $ticket_id
 * @property EstadoTicket|null $estado_anterior
 * @property EstadoTicket $estado_nuevo
 * @property int|null $actor_usuario_id
 * @property string $actor_rol
 * @property string|null $motivo
 * @property Carbon $created_at
 */
class HistorialDeTicket extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sop_ticket_cambios_estado';

    /** @var list<string> */
    protected $fillable = ['ticket_id', 'estado_anterior', 'estado_nuevo', 'actor_usuario_id', 'actor_rol', 'motivo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'actor_usuario_id' => 'integer',
            'estado_anterior' => EstadoTicket::class,
            'estado_nuevo' => EstadoTicket::class,
        ];
    }
}
