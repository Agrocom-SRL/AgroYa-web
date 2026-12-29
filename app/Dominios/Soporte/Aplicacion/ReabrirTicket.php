<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Soporte\Aplicacion\MaquinaEstados\MaquinaEstadosTicket;
use App\Dominios\Soporte\Contratos\Eventos\TicketReabierto;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\HistorialDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Reabre un ticket cerrado: vuelve a `abierto`. La persona puede hacerlo durante `soporte.reabrir_dias`
 * (14) desde que se cerró y respetando el tope de tickets sin cerrar; soporte, siempre. Un ticket que no
 * está cerrado responde 409.
 */
final class ReabrirTicket
{
    public function __construct(
        private readonly MaquinaEstadosTicket $estados,
        private readonly ParticipanteDeTicket $participantes,
        private readonly ParametrosDeSoporte $parametros,
        private readonly CuentasVigentes $cuentas,
    ) {}

    /** @throws TicketInvalido */
    public function comoPersona(int $usuarioId, int $ticketId): Ticket
    {
        $parte = $this->participantes->parteDe($usuarioId);
        $ticket = $this->participantes->ticket($usuarioId, $ticketId);

        if ($ticket->estado !== EstadoTicket::Cerrado) {
            throw TicketInvalido::noEstaCerrado();
        }

        if ($ticket->cerrado_en !== null && $ticket->cerrado_en->copy()->addDays($this->parametros->reabrirDias())->isPast()) {
            throw TicketInvalido::reaperturaVencida($this->parametros->reabrirDias());
        }

        $sinCerrar = Ticket::query()->where('usuario_id', $usuarioId)->where('estado', '!=', EstadoTicket::Cerrado->value)->count();

        if ($sinCerrar >= $this->parametros->abiertosMax()) {
            throw TicketInvalido::limiteDeAbiertos($this->parametros->abiertosMax());
        }

        return DB::transaction(function () use ($ticket, $usuarioId, $parte): Ticket {
            $this->cuentas->bloquear([$usuarioId]);
            $reabierto = $this->reabrir($ticket, $usuarioId, $parte->value);

            // La fila de historial de esta transición (el ticket sigue bloqueado) identifica la reapertura.
            $reapertura = (int) HistorialDeTicket::query()->where('ticket_id', $reabierto->id)->max('id');

            event(new TicketReabierto($reabierto->id, $reapertura, $usuarioId));

            return $reabierto;
        });
    }

    /** @throws TicketInvalido */
    public function comoSoporte(int $actorUsuarioId, int $ticketId): Ticket
    {
        $ticket = Ticket::query()->find($ticketId) ?? throw TicketInvalido::ticketAjeno();

        if ($ticket->estado !== EstadoTicket::Cerrado) {
            throw TicketInvalido::noEstaCerrado();
        }

        // Con los datos ya borrados (ADR 0112) no queda a quién responder.
        if ($ticket->datos_borrados_en !== null) {
            throw TicketInvalido::noAdmiteMensajes();
        }

        return $this->reabrir($ticket, $actorUsuarioId, 'soporte');
    }

    private function reabrir(Ticket $ticket, int $actorUsuarioId, string $rol): Ticket
    {
        return $this->estados->transicionar($ticket, EstadoTicket::Abierto, $actorUsuarioId, $rol, null, [
            'cerrado_en' => null,
            'cerrado_por_rol' => null,
            'ultima_actividad_en' => now(),
        ]);
    }
}
