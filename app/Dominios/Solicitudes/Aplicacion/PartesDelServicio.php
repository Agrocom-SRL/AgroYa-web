<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Calificaciones\Contratos\DatosDeRescision;
use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Carbon;

/**
 * De qué lado de un trabajo adjudicado está una cuenta (el cliente de la solicitud, o el titular u operador del proveedor
 * adjudicado), a quién se avisa del otro lado y los datos del trabajo que pide `Calificaciones` (ADR 0052 y 0057).
 * Quien no es parte ve la solicitud como inexistente (404, invariante 5 de CLAUDE.md).
 */
final class PartesDelServicio
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    /**
     * `cliente` o `proveedor`.
     *
     * @throws SolicitudInvalida `solicitudAjena` si la cuenta no es de ninguno.
     */
    public function de(SolicitudServicio $solicitud, int $usuarioId): string
    {
        if ($solicitud->cliente->usuario_id === $usuarioId) {
            return PenalizacionesPorRescision::CLIENTE;
        }

        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        if ($proveedor !== null && $solicitud->proveedor_id !== null && $solicitud->proveedor_id === $proveedor->id) {
            return PenalizacionesPorRescision::PROVEEDOR;
        }

        throw SolicitudInvalida::solicitudAjena();
    }

    /**
     * Las cuentas que reciben los avisos de la parte contraria a `$parte`.
     *
     * @return list<int>
     */
    public function usuariosDeLaContraparte(SolicitudServicio $solicitud, string $parte): array
    {
        return $parte === PenalizacionesPorRescision::CLIENTE
            ? ($solicitud->proveedor_id === null ? [] : $this->proveedores->usuariosDeAviso($solicitud->proveedor_id))
            : [$solicitud->cliente->usuario_id];
    }

    /**
     * Las cuentas de las dos partes.
     *
     * @return list<int>
     */
    public function usuariosDeAmbas(SolicitudServicio $solicitud): array
    {
        return array_values(array_unique([...$this->usuariosDeLaContraparte($solicitud, 'cliente'), $solicitud->cliente->usuario_id]));
    }

    public function datosDeRescision(SolicitudServicio $solicitud, string $parte, int $usuarioId): DatosDeRescision
    {
        return new DatosDeRescision(
            solicitudId: $solicitud->id,
            parte: $parte,
            cuentaUsuarioId: $usuarioId,
            clienteId: $solicitud->cliente_id,
            proveedorId: $solicitud->proveedor_id,
            adjudicadaEn: $solicitud->adjudicada_en ?? $solicitud->updated_at,
            inicioDesde: $this->instante($solicitud->inicio_desde),
            iniciada: $solicitud->iniciada_en !== null,
        );
    }

    /** El instante en que abre un día de Bolivia (las fechas del rango son días, no instantes). */
    public function instante(?Carbon $fecha): ?Carbon
    {
        return $fecha === null ? null : Carbon::parse($fecha->toDateString(), (string) config('penalizaciones.zona_horaria', 'America/La_Paz'))->startOfDay();
    }

    /** El primer instante del día siguiente al último del rango: desde ahí el rango «pasó». */
    public function finDelRango(?Carbon $fecha): ?Carbon
    {
        return $this->instante($fecha)?->addDay();
    }
}
