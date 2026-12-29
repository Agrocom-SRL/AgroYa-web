<?php

namespace App\Dominios\Soporte\Aplicacion\MaquinaEstados;

use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Dominio\TransicionesTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\HistorialDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Única clase que crea y cambia el `estado` de un ticket (invariante 7 de CLAUDE.md): consulta
 * {@see TransicionesTicket} antes de escribir y deja una fila de historial por cada cambio, con
 * autor, rol y motivo. Todo ocurre en una transacción con la fila bloqueada: soporte y la persona
 * actuando a la vez no se pisan.
 */
final class MaquinaEstadosTicket
{
    /**
     * Crea el ticket `abierto` con su fila inicial de historial.
     *
     * @param  array<string, mixed>  $atributos  sin `estado`: lo fija esta clase.
     */
    public function crear(array $atributos, ?int $actorUsuarioId, string $actorRol): Ticket
    {
        return DB::transaction(function () use ($atributos, $actorUsuarioId, $actorRol): Ticket {
            $ticket = new Ticket($atributos);
            $ticket->estado = EstadoTicket::Abierto;
            $ticket->save();

            $this->registrar($ticket, null, EstadoTicket::Abierto, $actorUsuarioId, $actorRol, null);

            return $ticket;
        });
    }

    /**
     * @param  array<string, mixed>  $cambios  atributos que se fijan junto con el estado (atención, cierre, actividad).
     *
     * @throws TicketInvalido si la tabla no admite el paso.
     */
    public function transicionar(Ticket $ticket, EstadoTicket $hacia, ?int $actorUsuarioId, string $actorRol, ?string $motivo = null, array $cambios = []): Ticket
    {
        return DB::transaction(function () use ($ticket, $hacia, $actorUsuarioId, $actorRol, $motivo, $cambios): Ticket {
            /** @var Ticket $actual */
            $actual = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            $desde = $actual->estado;

            if (! TransicionesTicket::permitida($desde, $hacia)) {
                throw TicketInvalido::transicionNoPermitida($desde->value, $hacia->value);
            }

            $actual->forceFill([...$cambios, 'estado' => $hacia])->save();
            $this->registrar($actual, $desde, $hacia, $actorUsuarioId, $actorRol, $motivo);

            return $actual;
        });
    }

    /** Anota actividad en el hilo sin cambiar el estado (un mensaje que no mueve el ticket). */
    public function registrarActividad(Ticket $ticket, ?int $atendidoPor = null): Ticket
    {
        $cambios = ['ultima_actividad_en' => now()];

        if ($atendidoPor !== null && $ticket->atendido_por === null) {
            $cambios['atendido_por'] = $atendidoPor;
        }

        $ticket->forceFill($cambios)->save();

        return $ticket;
    }

    private function registrar(Ticket $ticket, ?EstadoTicket $desde, EstadoTicket $hacia, ?int $actorUsuarioId, string $actorRol, ?string $motivo): void
    {
        HistorialDeTicket::query()->create([
            'ticket_id' => $ticket->id,
            'estado_anterior' => $desde,
            'estado_nuevo' => $hacia,
            'actor_usuario_id' => $actorUsuarioId,
            'actor_rol' => $actorRol,
            'motivo' => $motivo === null ? null : trim($motivo),
        ]);
    }
}
