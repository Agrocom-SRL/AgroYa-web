<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/**
 * Número de referencia de una cuenta de app (`sec_contactos_referencia`, ADR 0109). Son datos de un tercero:
 * la otra parte los ve solo tras adjudicar y se borran con la cuenta.
 *
 * @property int $id
 * @property int $usuario_id
 * @property string $nombre
 * @property string $telefono
 */
class SecContactoReferencia extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sec_contactos_referencia';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'nombre', 'telefono'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['usuario_id' => 'integer'];
    }
}
