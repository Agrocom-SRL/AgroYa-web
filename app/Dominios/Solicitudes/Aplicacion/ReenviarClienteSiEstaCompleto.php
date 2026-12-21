<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;

/**
 * Reacciona a `Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados` (ADR 0100, punto D.14): un
 * cliente rechazado que ya tiene toda foto obligatoria subida (aprobada o en revisión) vuelve solo a la cola
 * de revisión. Sustituye a la llamada directa que hacía `VerificacionDeCliente::reenviarSiEstaCompleta` antes
 * de que la subida pasara a `Verificacion` y se anunciara por evento: la regla («solo si está rechazado y ya
 * no le falta nada») es la misma, ahora disparada por el oyente en vez de por la propia subida.
 */
final class ReenviarClienteSiEstaCompleto
{
    public function __construct(
        private readonly VerificacionDocumental $verificacion,
        private readonly CambiarEstadoDeCliente $cambiarEstado,
    ) {}

    public function ejecutar(int $clienteId, int $actorUsuarioId): void
    {
        $cliente = Cliente::query()->find($clienteId, ['id', 'estado']);

        if ($cliente === null || $cliente->estado !== EstadoAprobacion::Rechazado) {
            return;
        }

        if ($this->verificacion->sinSubir('cliente', $clienteId) !== []) {
            return;
        }

        $this->cambiarEstado->ejecutar($clienteId, AccionAprobacion::Reenviar, null, $actorUsuarioId, OrigenCambio::Solicitante);
    }
}
