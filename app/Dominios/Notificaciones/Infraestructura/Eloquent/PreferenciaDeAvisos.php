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
 * @property bool $silencio_activo Horario de silencio encendido (ADR 0099, B)
 * @property string|null $silencio_desde HH:MM:SS, hora de La Paz
 * @property string|null $silencio_hasta HH:MM:SS, hora de La Paz
 * @property list<string>|null $categorias_apagadas ids de {@see CategoriaDeAviso}
 */
class PreferenciaDeAvisos extends ModeloDominio
{
    protected $table = 'ntf_preferencias_avisos';

    /** @var list<string> */
    protected $fillable = ['usuario_id', 'general', 'categorias_apagadas', 'silencio_activo', 'silencio_desde', 'silencio_hasta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['usuario_id' => 'integer', 'general' => 'boolean', 'silencio_activo' => 'boolean', 'categorias_apagadas' => 'array'];
    }
}
