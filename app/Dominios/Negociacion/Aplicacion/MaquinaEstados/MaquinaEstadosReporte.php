<?php

namespace App\Dominios\Negociacion\Aplicacion\MaquinaEstados;

use App\Dominios\Negociacion\Dominio\EstadoDeReporte;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Dominio\ResolucionDeReporte;
use App\Dominios\Negociacion\Dominio\TransicionesReporte;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use Illuminate\Support\Carbon;

/**
 * Único lugar donde cambia el estado de un reporte del chat (invariante 7 de CLAUDE.md): consulta la tabla de
 * transiciones antes de escribir. Resolver deja la decisión, su motivo y su autor, y libera `clave_abierta` para que
 * quien reportó pueda volver a reportar lo mismo.
 */
final class MaquinaEstadosReporte
{
    /** @throws NegociacionInvalida `reporte_resuelto` (409) */
    public function resolver(Reporte $reporte, ResolucionDeReporte $resolucion, string $motivo, int $actorUsuarioId): Reporte
    {
        if (! TransicionesReporte::permitida($reporte->estado, EstadoDeReporte::Resuelto)) {
            throw NegociacionInvalida::conflicto('reporte_resuelto');
        }

        $reporte->forceFill([
            'estado' => EstadoDeReporte::Resuelto,
            'clave_abierta' => null,
            'resolucion' => $resolucion,
            'resolucion_motivo' => $motivo,
            'resuelto_por' => $actorUsuarioId,
            'resuelto_en' => Carbon::now(),
        ])->save();

        return $reporte;
    }
}
