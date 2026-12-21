<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\OleadasDeAvisos;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;

/**
 * Al abrirse una solicitud abre su ciclo de avisos y avisa al primer anillo de cuentas de proveedor aprobadas y disponibles cuyos
 * filtros la dejan pasar (`negociacion-contrato.md` §7). Los anillos siguientes los avisa `negociacion:avanzar-oleadas`
 * ({@see OleadasDeAvisos}); una cuenta no se avisa dos veces en un ciclo.
 */
final class AvisarNuevaSolicitud
{
    public function __construct(private readonly OleadasDeAvisos $oleadas) {}

    public function handle(SolicitudAbierta $evento): void
    {
        $this->oleadas->abrirCiclo($evento);
    }
}
