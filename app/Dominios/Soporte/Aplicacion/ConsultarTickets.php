<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\AdjuntoDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Lo que la persona ve de sus tickets. Parte de la cuenta (invariante 5 de CLAUDE.md): solo los suyos; el de
 * otra cuenta responde 404. Soporte lee desde el panel, no por acá.
 */
final class ConsultarTickets
{
    private const POR_PAGINA = 20;

    public function __construct(
        private readonly ParticipanteDeTicket $participantes,
        private readonly AlmacenDeMedios $almacen,
    ) {}

    /**
     * Los tickets de la cuenta, del más nuevo al más viejo (sin su hilo).
     *
     * @return LengthAwarePaginator<int, Ticket>
     *
     * @throws TicketInvalido
     */
    public function propios(int $usuarioId, ?string $estado = null, int $pagina = 1): LengthAwarePaginator
    {
        $this->participantes->parteDe($usuarioId);

        return Ticket::query()
            ->where('usuario_id', $usuarioId)
            ->when(EstadoTicket::tryFrom((string) $estado), fn ($consulta, EstadoTicket $e) => $consulta->where('estado', $e->value))
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA, ['*'], 'page', max(1, $pagina));
    }

    /**
     * Un ticket de la cuenta con su hilo y sus capturas.
     *
     * @throws TicketInvalido
     */
    public function uno(int $usuarioId, int $ticketId): Ticket
    {
        $this->participantes->parteDe($usuarioId);

        return $this->participantes->ticket($usuarioId, $ticketId)->load(['mensajes', 'adjuntos']);
    }

    /**
     * La captura de un ticket de la cuenta, lista para servirse.
     *
     * @return array{0: AdjuntoDeTicket, 1: string} el adjunto y la ruta absoluta de la variante servible.
     *
     * @throws TicketInvalido `adjuntoAjeno` (404) si no existe, no es de la cuenta o el archivo ya no está.
     */
    public function adjunto(int $usuarioId, int $adjuntoId, VarianteDeMedio $variante): array
    {
        $this->participantes->parteDe($usuarioId);

        $adjunto = AdjuntoDeTicket::query()->find($adjuntoId);

        if ($adjunto === null || ! Ticket::query()->where('usuario_id', $usuarioId)->whereKey($adjunto->ticket_id)->exists()) {
            throw TicketInvalido::adjuntoAjeno();
        }

        $ruta = $this->almacen->rutaAbsoluta($adjunto->archivo, $variante) ?? throw TicketInvalido::adjuntoAjeno();

        return [$adjunto, $ruta];
    }
}
