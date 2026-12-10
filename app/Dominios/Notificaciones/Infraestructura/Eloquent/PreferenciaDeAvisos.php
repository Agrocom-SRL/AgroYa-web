<?php

namespace App\Dominios\Notificaciones\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;

/**
 * Preferencias de aviso de una cuenta (`ntf_preferencias_avisos`, ADR 0072): el interruptor general y las categorías que
 * apagó. Una fila por cuenta; sin fila, todo está encendido.
 *
 * @property int $id
 * @property int $usuario_id
 * @property bool $general
 * @property list<string>|null $categorias_apagadas ids de {@see CategoriaDeAviso}
 */
class PreferenciaDeAvisos extends ModeloDominio
{
    protected $table = 'ntf_preferencias_avisos';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'general', 'categorias_apagadas'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['usuario_id' => 'integer', 'general' => 'boolean', 'categorias_apagadas' => 'array'];
    }
}
