<?php

namespace App\Dominios\Negociacion\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Negociacion\Dominio\MotivoDeLiberacion;
use Illuminate\Support\Carbon;

/**
 * La reserva de una solicitud preferente en un ciclo de avisos (`neg_reservas`, ADR 0120).
 *
 * @property int $id
 * @property int $solicitud_id
 * @property int $ciclo
 * @property Carbon $hasta
 * @property Carbon|null $liberada_en
 * @property MotivoDeLiberacion|null $motivo_liberacion
 */
class Reserva extends ModeloDominio
{
    protected $table = 'neg_reservas';

    /** @var list<string> */
    protected $fillable = ['solicitud_id', 'ciclo', 'hasta', 'liberada_en', 'motivo_liberacion'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'hasta' => 'datetime',
            'liberada_en' => 'datetime',
            'motivo_liberacion' => MotivoDeLiberacion::class,
        ];
    }
}
