<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Soporte\Aplicacion\MaquinaEstados\MaquinaEstadosTicket;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Support\Carbon;

/**
 * Cierre automático (ADR 0057): un ticket `respondido` cuya persona no contesta en `soporte.autocierre_dias` (7) se
 * cierra solo, con el rol `sistema`. La persona puede reabrirlo. Idempotente.
 */
final class CerrarTicketsSinRespuesta
{
    public function __construct(
        private readonly MaquinaEstadosTicket $estados,
        private readonly ParametrosDeSoporte $parametros,
    ) {}

    /** @return int cuántos tickets se cerraron. */
    public function ejecutar(?Carbon $ahora = null): int
    {
        $limite = ($ahora ?? now())->copy()->subDays($this->parametros->autocierreDias());
        $cerrados = 0;

        Ticket::query()
            ->where('estado', EstadoTicket::Respondido->value)
            ->where('ultima_actividad_en', '<=', $limite)
            ->orderBy('id')
            ->get()
            ->each(function (Ticket $ticket) use (&$cerrados, $ahora): void {
                try {
                    $this->estados->transicionar($ticket, EstadoTicket::Cerrado, null, 'sistema', __('soporte.historial.autocierre', ['dias' => $this->parametros->autocierreDias()]), [
                        'cerrado_en' => $ahora ?? now(),
                        'cerrado_por_rol' => 'sistema',
                    ]);
                    $cerrados++;
                } catch (TicketInvalido) {
                    // Cambió de estado entre la lectura y el bloqueo: ya no corresponde cerrarlo.
                }
            });

        return $cerrados;
    }
}
