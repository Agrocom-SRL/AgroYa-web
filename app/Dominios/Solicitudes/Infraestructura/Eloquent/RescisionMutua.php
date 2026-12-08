<?php

namespace App\Dominios\Solicitudes\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;
use Illuminate\Support\Carbon;

/**
 * Propuesta de terminar el trabajo de común acuerdo (`sol_rescisiones_mutuas`, ADR 0057): la hace una parte y la otra la
 * confirma o la rechaza en 48 h. Confirmada, el trabajo se rescinde sin penalización.
 *
 * @property int $id
 * @property int $solicitud_id
 * @property string $propuesta_por `cliente` o `proveedor`
 * @property int $proponente_usuario_id
 * @property string $motivo
 * @property string $estado `pendiente`, `aceptada`, `rechazada` o `vencida`
 * @property Carbon $vence_en
 * @property int|null $respondida_por_usuario_id
 * @property Carbon|null $respondida_en
 */
class RescisionMutua extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sol_rescisiones_mutuas';

    /** @var list<string> */
    protected $fillable = ['solicitud_id', 'propuesta_por', 'proponente_usuario_id', 'motivo', 'estado', 'vence_en', 'respondida_por_usuario_id', 'respondida_en'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'solicitud_id' => 'integer',
            'proponente_usuario_id' => 'integer',
            'respondida_por_usuario_id' => 'integer',
            'vence_en' => 'datetime',
            'respondida_en' => 'datetime',
        ];
    }
}
