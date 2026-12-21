<?php

namespace App\Dominios\Negociacion\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Negociacion\Dominio\ResultadoDeAviso;
use Illuminate\Support\Carbon;

/**
 * El aviso de «nueva solicitud» que recibió una cuenta de operador (`neg_solicitud_avisos`, ADR 0099, B).
 *
 * @property int $id
 * @property int $solicitud_id
 * @property int $proveedor_id
 * @property int $usuario_id
 * @property int $ciclo
 * @property int $paso
 * @property Carbon $avisado_en
 * @property Carbon|null $entregado_en
 * @property Carbon|null $visto_en
 * @property Carbon|null $respondido_en
 * @property ResultadoDeAviso $resultado
 */
class AvisoDeSolicitud extends ModeloDominio
{
    protected $table = 'neg_solicitud_avisos';

    /** @var list<string> */
    protected $fillable = ['solicitud_id', 'proveedor_id', 'usuario_id', 'ciclo', 'paso', 'avisado_en', 'entregado_en', 'visto_en', 'respondido_en', 'resultado'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'solicitud_id' => 'integer',
            'proveedor_id' => 'integer',
            'usuario_id' => 'integer',
            'ciclo' => 'integer',
            'paso' => 'integer',
            'avisado_en' => 'datetime',
            'entregado_en' => 'datetime',
            'visto_en' => 'datetime',
            'respondido_en' => 'datetime',
            'resultado' => ResultadoDeAviso::class,
        ];
    }
}
