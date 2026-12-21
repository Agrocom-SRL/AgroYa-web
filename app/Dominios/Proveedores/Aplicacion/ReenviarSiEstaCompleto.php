<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;

/**
 * Reacciona a `Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados` (ADR 0100, punto D.14): un
 * proveedor o un operador rechazado que ya tiene toda foto obligatoria subida (aprobada o en revisión) vuelve
 * solo a la cola de revisión, igual que el cliente. Antes de esta fase, la app tenía que llamar aparte a
 * `POST /api/proveedores/mi/reenviar` (que sigue respondiendo, solo por compatibilidad); con esto, ya no hace
 * falta: la app simplemente deja de verla pedir el paso explícito.
 *
 * Llama directo a {@see ResolverAprobacion} (no a {@see ReenviarARevision}): el alcance ya lo validó quien
 * subió el documento (reacciona a un hecho de dominio ya ocurrido, no a una petición nueva de la API).
 */
final class ReenviarSiEstaCompleto
{
    public function __construct(
        private readonly VerificacionDocumental $verificacion,
        private readonly ResolverAprobacion $aprobacion,
    ) {}

    public function ejecutar(TipoSujetoProveedor $tipo, int $sujetoId, int $actorUsuarioId): void
    {
        $sujeto = match ($tipo) {
            TipoSujetoProveedor::Proveedor => Proveedor::query()->find($sujetoId, ['id', 'estado']),
            TipoSujetoProveedor::Operador => Operador::query()->find($sujetoId, ['id', 'estado']),
        };

        if ($sujeto === null || $sujeto->estado !== EstadoAprobacion::Rechazado) {
            return;
        }

        if ($this->verificacion->sinSubir($tipo->value, $sujetoId) !== []) {
            return;
        }

        $this->aprobacion->ejecutar($tipo, $sujetoId, AccionAprobacion::Reenviar, $actorUsuarioId, null, OrigenCambio::Solicitante);
    }
}
