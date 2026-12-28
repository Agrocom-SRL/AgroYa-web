<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\GuardarFotoSinMetadatos;
use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\AdjuntoDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Las capturas de un ticket (ADR 0057): imágenes en el disco privado, bajo `soporte/{ticket}/`, con
 * nombre generado por el servidor (ADR 0050) y sin los metadatos de la cámara (ADR 0107). Máximo por ticket (`medios.limites.por_entidad.soporte_ticket`),
 * por envío (`medios.limites.por_subida`) y peso (`medios.peso_maximo_kb`). Solo se guardan; nunca se editan.
 */
final class AdjuntosDeTicket
{
    public function __construct(
        private readonly AlmacenDeMedios $almacen,
        private readonly LimiteDeMedios $limites,
        private readonly GuardarFotoSinMetadatos $guardar,
    ) {}

    /**
     * @param  list<UploadedFile>  $archivos
     * @return list<AdjuntoDeTicket>
     *
     * @throws TicketInvalido
     */
    public function guardar(Ticket $ticket, ?int $mensajeId, int $usuarioId, array $archivos): array
    {
        if ($archivos === []) {
            return [];
        }

        $maximoKb = max(1, (int) config('medios.peso_maximo_kb', 300));

        foreach ($archivos as $archivo) {
            if ($archivo->getSize() > $maximoKb * 1024) {
                throw TicketInvalido::adjuntoMuyGrande($maximoKb);
            }
        }

        $existentes = AdjuntoDeTicket::query()->where('ticket_id', $ticket->id)->count();

        if (count($archivos) > $this->limites->porSubida() || $this->limites->excede('soporte_ticket', $existentes, count($archivos))) {
            throw TicketInvalido::limiteDeAdjuntos($this->limites->porEntidad('soporte_ticket'));
        }

        $guardados = [];
        $rutas = [];

        try {
            foreach ($archivos as $archivo) {
                $foto = $this->guardar->ejecutar($archivo, "soporte/{$ticket->id}") ?? throw TicketInvalido::capturaIlegible();
                $rutas[] = $foto->ruta;

                $guardados[] = AdjuntoDeTicket::query()->create([
                    'ticket_id' => $ticket->id,
                    'mensaje_id' => $mensajeId,
                    'subido_por_usuario_id' => $usuarioId,
                    'archivo' => $foto->ruta,
                    'mime' => $foto->mime,
                    'peso' => $foto->bytes,
                ]);
            }
        } catch (Throwable $falla) {
            foreach ($rutas as $ruta) {
                $this->almacen->borrar($ruta);
            }

            throw $falla;
        }

        return $guardados;
    }
}
