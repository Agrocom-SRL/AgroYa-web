<?php

namespace App\Dominios\Solicitudes\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo;

/**
 * Tipo de cultivo del catálogo que mantiene el administrador (`sol_cultivos`). La app del cliente
 * lo ofrece como sugerencia; el cultivo de un terreno sigue siendo texto libre y no referencia esta tabla.
 *
 * @property int $id
 * @property string $nombre
 * @property CategoriaDeCultivo $categoria
 * @property bool $activo
 */
class Cultivo extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sol_cultivos';

    /** @var list<string> */
    protected $fillable = ['nombre', 'categoria', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activo' => 'boolean', 'categoria' => CategoriaDeCultivo::class];
    }
}
