<?php

namespace App\Dominios\Solicitudes\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Support\Carbon;

/**
 * Propuesta de un rango de inicio nuevo (`sol_reprogramaciones`, ADR 0058): la hace una parte y la otra la acepta o la rechaza
 * en 48 h. Aceptada, el rango de la solicitud cambia sin penalización; rechazada o vencida, sigue el vigente.
 *
 * @property int $id
 * @property int $solicitud_id
 * @property string $propuesta_por `cliente` o `proveedor`
 * @property int $proponente_usuario_id
 * @property Carbon $inicio_desde
 * @property Carbon $inicio_hasta
 * @property string|null $motivo
 * @property string $estado `pendiente`, `aceptada`, `rechazada` o `vencida`
 * @property Carbon $vence_en
 * @property int|null $respondida_por_usuario_id
 * @property Carbon|null $respondida_en
 */
class Reprogramacion extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sol_reprogramaciones';

    /** @var list<string> */
    protected $fillable = ['solicitud_id', 'propuesta_por', 'proponente_usuario_id', 'inicio_desde', 'inicio_hasta', 'motivo', 'estado', 'vence_en', 'respondida_por_usuario_id', 'respondida_en'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'solicitud_id' => 'integer',
            'proponente_usuario_id' => 'integer',
            'respondida_por_usuario_id' => 'integer',
            'inicio_desde' => 'date',
            'inicio_hasta' => 'date',
            'vence_en' => 'datetime',
            'respondida_en' => 'datetime',
        ];
    }
}
