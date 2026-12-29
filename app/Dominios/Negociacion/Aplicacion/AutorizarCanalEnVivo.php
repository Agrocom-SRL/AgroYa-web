<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Negociacion\Contratos\OfertaVigenteDelProveedor;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;

/**
 * Quién puede suscribirse a cada canal privado del socket (invariante 5 de CLAUDE.md). Se consulta la
 * base en cada suscripción, sin caché; ante la duda responde `false` y nunca lanza.
 *
 * - `usuario.{id}`: solo la propia cuenta.
 * - Con una restricción vigente (ADR 0058) se conservan la propia cuenta y los trabajos ya adjudicados; el mercado, no.
 * - `solicitud.{id}`: el cliente dueño y el proveedor (titular u operador) con oferta vigente o adjudicado.
 * - `conversacion.{solicitudId}.{proveedorId}`: el chat del servicio, con la misma regla que `GET /api/solicitudes/{id}/mensajes`
 *   ({@see Participantes::lado()}): el cliente dueño y las cuentas del proveedor adjudicado.
 */
final class AutorizarCanalEnVivo
{
    public function __construct(
        private readonly PasosDeSolicitud $solicitudes,
        private readonly LecturaProveedores $proveedores,
        private readonly OfertaVigenteDelProveedor $ofertas,
        private readonly Participantes $participantes,
        private readonly RestriccionesDeCuenta $restricciones,
    ) {}

    public function usuario(int $usuarioId, int $canalUsuarioId): bool
    {
        return $usuarioId === $canalUsuarioId;
    }

    public function solicitud(int $usuarioId, int $solicitudId): bool
    {
        $solicitud = $this->solicitudes->datos($solicitudId);

        // Sin adjudicar es mercado: la cuenta restringida no entra.
        if ($solicitud === null || ($solicitud->proveedorId === null && $this->restringida($usuarioId))) {
            return false;
        }

        if ($solicitud->clienteUsuarioId === $usuarioId) {
            return true;
        }

        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        if ($proveedor === null) {
            return false;
        }

        return $solicitud->proveedorId === $proveedor->id
            || (! $this->restringida($usuarioId) && $this->ofertas->existe($solicitudId, $proveedor->id));
    }

    public function conversacion(int $usuarioId, int $solicitudId, int $proveedorId): bool
    {
        try {
            [$solicitud] = $this->participantes->lado($usuarioId, $solicitudId);
        } catch (NegociacionInvalida) {
            return false;
        }

        // El hilo es el de la solicitud con SU proveedor adjudicado: nadie entra al de otro proveedor.
        return $solicitud->proveedorId !== null && $solicitud->proveedorId === $proveedorId;
    }

    private function restringida(int $usuarioId): bool
    {
        return $this->restricciones->restriccionVigente($usuarioId) !== null;
    }
}
