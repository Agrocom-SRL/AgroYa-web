<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Soporte\Aplicacion\MaquinaEstados\MaquinaEstadosTicket;
use App\Dominios\Soporte\Contratos\Eventos\TicketConRespuesta;
use App\Dominios\Soporte\Contratos\Eventos\TicketRespondido;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\MensajeDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use App\Dominios\Soporte\Infraestructura\Jobs\EnviarRespuestaDeTicketWeb;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Un mensaje en el hilo de un ticket: de la persona (`POST /soporte/tickets/{id}/mensajes`, en la app) o de
 * soporte (en el panel). Solo mientras el ticket no está cerrado: uno cerrado se reabre, no se escribe. Solo se
 * inserta; nunca se edita (un solo escritor por registro).
 *
 * - Soporte: el ticket pasa a `respondido` (o sigue ahí) y se avisa a la persona en la campana de la app.
 * - Persona: si soporte había respondido, el ticket vuelve a `en_atencion`; se avisa a soporte.
 */
final class AgregarMensajeDeTicket
{
    public function __construct(
        private readonly MaquinaEstadosTicket $estados,
        private readonly ParticipanteDeTicket $participantes,
        private readonly AdjuntosDeTicket $adjuntos,
        private readonly ParametrosDeSoporte $parametros,
        private readonly CuentasVigentes $cuentas,
    ) {}

    /**
     * @param  list<UploadedFile>  $capturas
     *
     * @throws TicketInvalido
     */
    public function comoPersona(int $usuarioId, int $ticketId, string $texto, array $capturas = []): MensajeDeTicket
    {
        $parte = $this->participantes->parteDe($usuarioId);
        $ticket = $this->participantes->ticket($usuarioId, $ticketId);

        return DB::transaction(function () use ($ticket, $usuarioId, $parte, $texto, $capturas): MensajeDeTicket {
            $this->cuentas->bloquear([$usuarioId]);
            $mensaje = $this->insertar($ticket, $usuarioId, $parte->value, $texto, $capturas);

            if ($ticket->estado === EstadoTicket::Respondido) {
                $this->estados->transicionar($ticket, EstadoTicket::EnAtencion, $usuarioId, $parte->value, null, ['ultima_actividad_en' => now()]);
            } else {
                $this->estados->registrarActividad($ticket);
            }

            event(new TicketConRespuesta($ticket->id, $mensaje->id));

            return $mensaje;
        });
    }

    /**
     * @param  list<UploadedFile>  $capturas
     *
     * @throws TicketInvalido
     */
    public function comoSoporte(int $actorUsuarioId, int $ticketId, string $texto, array $capturas = []): MensajeDeTicket
    {
        $ticket = Ticket::query()->find($ticketId) ?? throw TicketInvalido::ticketAjeno();

        return DB::transaction(function () use ($ticket, $actorUsuarioId, $texto, $capturas): MensajeDeTicket {
            if ($ticket->datos_borrados_en !== null) {
                throw TicketInvalido::noAdmiteMensajes();
            }

            $mensaje = $this->insertar($ticket, $actorUsuarioId, 'soporte', $texto, $capturas);

            // Web sin correo: es una anotación, la persona no la recibe; el ticket no pasa a `respondido` ni se autocierra.
            $soloAnotacion = $ticket->esDeLaWeb() && $ticket->contacto_correo === null;

            if ($soloAnotacion || $ticket->estado === EstadoTicket::Respondido) {
                $this->estados->registrarActividad($ticket, $actorUsuarioId);
            } else {
                $this->estados->transicionar($ticket, EstadoTicket::Respondido, $actorUsuarioId, 'soporte', null, [
                    'ultima_actividad_en' => now(),
                    'atendido_por' => $ticket->atendido_por ?? $actorUsuarioId,
                ]);
            }

            if ($ticket->usuario_id !== null) {
                event(new TicketRespondido($ticket->id, $mensaje->id, $ticket->usuario_id));
            } elseif ($ticket->contacto_correo !== null) {
                // Sin cuenta no hay campana: la respuesta sale por correo, en cola y solo si la transacción se confirma.
                EnviarRespuestaDeTicketWeb::dispatch($ticket->id, $mensaje->id)->afterCommit();
            }

            return $mensaje;
        });
    }

    /**
     * @param  list<UploadedFile>  $capturas
     *
     * @throws TicketInvalido
     */
    private function insertar(Ticket $ticket, int $usuarioId, string $rol, string $texto, array $capturas): MensajeDeTicket
    {
        $texto = trim($texto);

        if ($texto === '') {
            throw TicketInvalido::textoRequerido('texto');
        }

        if (! $ticket->estado->estaVivo()) {
            throw TicketInvalido::noAdmiteMensajes();
        }

        $mensaje = MensajeDeTicket::query()->create([
            'ticket_id' => $ticket->id,
            'autor_usuario_id' => $usuarioId,
            'autor_rol' => $rol,
            'texto' => mb_substr($texto, 0, $this->parametros->textoMax()),
        ]);

        $this->adjuntos->guardar($ticket, $mensaje->id, $usuarioId, $capturas);

        return $mensaje;
    }
}
