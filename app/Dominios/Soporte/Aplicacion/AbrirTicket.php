<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Soporte\Aplicacion\MaquinaEstados\MaquinaEstadosTicket;
use App\Dominios\Soporte\Contratos\Eventos\TicketCreado;
use App\Dominios\Soporte\Dominio\CategoriaTicket;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Una persona abre un ticket de soporte desde su app (`POST /api/soporte/tickets`, ADR 0057).
 * Cualquier cuenta de app puede escribir, esté o no aprobada: soporte también es el camino de quien
 * espera su aprobación. Tope de tickets sin cerrar por cuenta; si habla de un servicio, debe ser suyo
 * (uno ajeno responde 404, invariante 5 de CLAUDE.md). Avisa a soporte.
 */
final class AbrirTicket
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
    public function ejecutar(int $usuarioId, string $categoria, string $asunto, string $detalle, ?string $app = null, ?string $versionApp = null, ?int $solicitudId = null, array $capturas = []): Ticket
    {
        $parte = $this->participantes->parteDe($usuarioId);

        if ($app !== null && $app !== $parte->app()) {
            throw TicketInvalido::appIncorrecta($parte->app());
        }

        $categoriaTicket = CategoriaTicket::tryFrom($categoria) ?? throw TicketInvalido::categoriaInvalida();

        if (! $categoriaTicket->admiteTicketsNuevos()) {
            throw TicketInvalido::categoriaReclamo();
        }
        $asunto = trim($asunto);
        $detalle = trim($detalle);

        if ($asunto === '') {
            throw TicketInvalido::textoRequerido('asunto');
        }

        if ($detalle === '') {
            throw TicketInvalido::textoRequerido('detalle');
        }

        if ($solicitudId !== null && ! $this->participantes->esServicioDeLaCuenta($usuarioId, $parte, $solicitudId)) {
            throw TicketInvalido::servicioAjeno();
        }

        $sinCerrar = Ticket::query()->where('usuario_id', $usuarioId)->where('estado', '!=', EstadoTicket::Cerrado->value)->count();

        if ($sinCerrar >= $this->parametros->abiertosMax()) {
            throw TicketInvalido::limiteDeAbiertos($this->parametros->abiertosMax());
        }

        return DB::transaction(function () use ($usuarioId, $parte, $categoriaTicket, $asunto, $detalle, $versionApp, $solicitudId, $capturas): Ticket {
            $this->cuentas->bloquear([$usuarioId]);
            $ticket = $this->estados->crear([
                'usuario_id' => $usuarioId,
                'tipo_cuenta' => $parte->value,
                'app' => $parte->app(),
                'version_app' => $versionApp === null || trim($versionApp) === '' ? null : mb_substr(trim($versionApp), 0, 30),
                'categoria' => $categoriaTicket->value,
                'asunto' => mb_substr($asunto, 0, $this->parametros->asuntoMax()),
                'detalle' => mb_substr($detalle, 0, $this->parametros->textoMax()),
                'solicitud_id' => $solicitudId,
                'ultima_actividad_en' => now(),
            ], $usuarioId, $parte->value);

            $this->adjuntos->guardar($ticket, null, $usuarioId, $capturas);

            event(new TicketCreado($ticket->id, $categoriaTicket->value, $parte->app()));

            return $ticket;
        });
    }
}
