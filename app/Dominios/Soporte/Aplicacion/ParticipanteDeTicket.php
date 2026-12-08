<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Solicitudes\Contratos\LecturaServicios;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Dominio\ParteDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;

/**
 * Quién es la cuenta dentro de soporte: el lado (cliente o proveedor) lo da el tipo de la
 * cuenta, y todo lo que la API devuelve parte de ella (invariante 5 de CLAUDE.md): un ticket
 * de otra cuenta responde 404. También dice si un servicio es de la cuenta, para el ticket
 * que habla de un servicio propio.
 */
final class ParticipanteDeTicket
{
    public function __construct(
        private readonly LecturaCuentas $cuentas,
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaServicios $servicios,
    ) {}

    /** @throws TicketInvalido `sinCuentaDeApp` (404) si la cuenta no es de cliente ni de proveedor. */
    public function parteDe(int $usuarioId): ParteDeTicket
    {
        $cuenta = $this->cuentas->porIds([$usuarioId])[$usuarioId] ?? null;

        return match ($cuenta?->tipoCuenta) {
            TipoCuenta::Cliente => ParteDeTicket::Cliente,
            TipoCuenta::Proveedor => ParteDeTicket::Proveedor,
            default => throw TicketInvalido::sinCuentaDeApp(),
        };
    }

    /** El ticket de la cuenta, o 404 si no existe o es de otra. */
    public function ticket(int $usuarioId, int $ticketId): Ticket
    {
        $ticket = Ticket::query()->where('usuario_id', $usuarioId)->find($ticketId);

        return $ticket ?? throw TicketInvalido::ticketAjeno();
    }

    /** Si el servicio es de la cuenta: el cliente que lo pidió o el proveedor (titular u operador) que lo presta. */
    public function esServicioDeLaCuenta(int $usuarioId, ParteDeTicket $parte, int $solicitudId): bool
    {
        $servicio = $this->servicios->datos($solicitudId);

        if ($servicio === null) {
            return false;
        }

        if ($parte === ParteDeTicket::Cliente) {
            return $servicio->clienteUsuarioId === $usuarioId;
        }

        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        return $proveedor !== null && $servicio->proveedorId === $proveedor->id;
    }
}
