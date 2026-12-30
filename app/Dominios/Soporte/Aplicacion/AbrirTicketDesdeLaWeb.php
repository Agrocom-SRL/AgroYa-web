<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Soporte\Aplicacion\MaquinaEstados\MaquinaEstadosTicket;
use App\Dominios\Soporte\Contratos\Eventos\TicketCreado;
use App\Dominios\Soporte\Dominio\TipoDeMensajeWeb;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Cualquiera, con o sin cuenta, escribe a la oficina desde `/soporte` (ADR 0112). El ticket no se vincula a ninguna
 * cuenta: el contacto es lo que la persona escribió, sin verificar. Avisa a soporte igual que los de las apps.
 */
final class AbrirTicketDesdeLaWeb
{
    public function __construct(private readonly MaquinaEstadosTicket $estados) {}

    public function ejecutar(string $nombre, ?string $correo, ?string $celular, TipoDeMensajeWeb $tipo, string $mensaje): Ticket
    {
        return DB::transaction(function () use ($nombre, $correo, $celular, $tipo, $mensaje): Ticket {
            $categoria = $tipo->categoria();

            $ticket = $this->estados->crear([
                'app' => Ticket::APP_WEB,
                'categoria' => $categoria->value,
                'asunto' => __('soporte.web.tipos.'.$tipo->value, [], 'es'),
                'detalle' => $mensaje,
                'contacto_nombre' => $nombre,
                'contacto_correo' => $correo,
                'contacto_celular' => $celular,
                'ultima_actividad_en' => now(),
            ], null, Ticket::APP_WEB);

            event(new TicketCreado($ticket->id, $categoria->value, Ticket::APP_WEB));

            return $ticket;
        });
    }
}
