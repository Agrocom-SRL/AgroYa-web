<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/**
 * El solicitante corrige lo que le rechazaron y vuelve a la cola de revisión
 * (`rechazado → pendiente`, especificación §5.2: «el solicitante puede
 * reenviar»). Solo puede reenviar lo que gestiona (ver
 * {@see AlcanceDelSolicitante}); la transición y el historial son de
 * {@see ResolverAprobacion}.
 *
 * **Idempotente si ya está `pendiente`** (invariante 3 de CLAUDE.md por analogía: una transición se anuncia una
 * sola vez). Desde el ADR 0100 punto D.14, completar el último documento obligatorio ya reenvía solo al sujeto
 * rechazado ({@see ReenviarSiEstaCompleto}, que reacciona a `DocumentosDeSujetoActualizados`). La app todavía
 * llama a este caso de uso después de esa subida: si para entonces el sujeto ya está `pendiente`, no hay
 * ninguna transición pendiente de aplicar y se responde éxito sin repetirla, sin fila de historial nueva y sin
 * avisar de nuevo. Cualquier otro estado que no admita reenviar (aprobado, suspendido, baja) sigue rechazándose
 * con `TransicionDeAprobacionInvalida`, igual que antes.
 */
final class ReenviarARevision
{
    public function __construct(
        private readonly AlcanceDelSolicitante $alcance,
        private readonly ResolverAprobacion $aprobacion,
    ) {}

    /**
     * @throws RegistroInvalido si la cuenta no gestiona al sujeto.
     */
    public function ejecutar(int $actorUsuarioId, TipoSujetoProveedor $tipo, int $sujetoId): void
    {
        if (! $this->alcance->puedeGestionar($actorUsuarioId, $tipo->value, $sujetoId)) {
            throw RegistroInvalido::sujetoAjeno();
        }

        if ($this->yaEstaPendiente($tipo, $sujetoId)) {
            return;
        }

        $this->aprobacion->ejecutar($tipo, $sujetoId, AccionAprobacion::Reenviar, $actorUsuarioId, null, OrigenCambio::Solicitante);
    }

    private function yaEstaPendiente(TipoSujetoProveedor $tipo, int $sujetoId): bool
    {
        $sujeto = match ($tipo) {
            TipoSujetoProveedor::Proveedor => Proveedor::query()->find($sujetoId, ['id', 'estado']),
            TipoSujetoProveedor::Operador => Operador::query()->find($sujetoId, ['id', 'estado']),
        };

        return $sujeto?->estado === EstadoAprobacion::Pendiente;
    }
}
