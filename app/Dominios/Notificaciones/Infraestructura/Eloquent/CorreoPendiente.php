<?php

namespace App\Dominios\Notificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use Illuminate\Support\Carbon;

/**
 * Algo que el administrador tiene que saber por correo (`ntf_correos_administrador`, ADR 0110). Solo identificadores.
 *
 * @property int $id
 * @property string $clave
 * @property string $grupo
 * @property string $tipo
 * @property int|null $actor_usuario_id
 * @property string $recurso_tipo
 * @property int $recurso_id
 * @property Carbon|null $enviado_en
 */
class CorreoPendiente extends ModeloDominio
{
    protected $table = 'ntf_correos_administrador';

    /** @var list<string> */
    protected $fillable = ['clave', 'grupo', 'tipo', 'actor_usuario_id', 'recurso_tipo', 'recurso_id', 'enviado_en'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['actor_usuario_id' => 'integer', 'recurso_id' => 'integer', 'enviado_en' => 'datetime'];
    }
}
