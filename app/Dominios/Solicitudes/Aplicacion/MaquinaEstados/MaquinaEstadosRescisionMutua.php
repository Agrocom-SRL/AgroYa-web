<?php

namespace App\Dominios\Solicitudes\Aplicacion\MaquinaEstados;

use App\Dominios\Solicitudes\Dominio\TransicionesPropuesta;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\RescisionMutua;

/**
 * Única clase que crea y cambia el `estado` de RescisionMutua (invariante 7 de CLAUDE.md, ADR 0058): `pendiente` →
 * `aceptada`, `rechazada` o `vencida`, según {@see TransicionesPropuesta}.
 *
 * @extends MaquinaEstadosPropuesta<RescisionMutua>
 */
final class MaquinaEstadosRescisionMutua extends MaquinaEstadosPropuesta
{
    protected function modelo(): string
    {
        return RescisionMutua::class;
    }
}
