<?php

namespace App\Dominios\Solicitudes\Aplicacion\MaquinaEstados;

use App\Dominios\Solicitudes\Dominio\TransicionesPropuesta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Reprogramacion;

/**
 * Única clase que crea y cambia el `estado` de Reprogramacion (invariante 7 de CLAUDE.md, ADR 0058): `pendiente` →
 * `aceptada`, `rechazada` o `vencida`, según {@see TransicionesPropuesta}.
 *
 * @extends MaquinaEstadosPropuesta<Reprogramacion>
 */
final class MaquinaEstadosReprogramacion extends MaquinaEstadosPropuesta
{
    protected function modelo(): string
    {
        return Reprogramacion::class;
    }
}
