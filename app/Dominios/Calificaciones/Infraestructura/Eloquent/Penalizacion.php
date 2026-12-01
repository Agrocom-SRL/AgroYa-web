<?php

namespace App\Dominios\Calificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/**
 * Penalización de quien rescinde un servicio (`cal_penalizaciones`, ADR 0052). La escribe
 * una sola vez el caso de uso de la rescisión y no se edita. `parte` es quien rescindió y
 * quien la recibe; `cliente_id` y `proveedor_id` son las dos partes del servicio.
 *
 * @property int $id
 * @property int $solicitud_id
 * @property string $parte `cliente` o `proveedor`
 * @property int $cliente_id
 * @property int|null $proveedor_id
 * @property int $autor_usuario_id
 * @property string $tipo `rescision`
 * @property string $motivo
 */
class Penalizacion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'cal_penalizaciones';

    /** @var list<string> */
    protected $fillable = ['solicitud_id', 'parte', 'cliente_id', 'proveedor_id', 'autor_usuario_id', 'tipo', 'motivo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'solicitud_id' => 'integer',
            'cliente_id' => 'integer',
            'proveedor_id' => 'integer',
            'autor_usuario_id' => 'integer',
        ];
    }
}
