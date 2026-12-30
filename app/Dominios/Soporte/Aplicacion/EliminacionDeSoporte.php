<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use App\Dominios\Seguridad\Contratos\ImpideEliminacionPorOficina;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\AdjuntoDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\MensajeDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Soporte aporta a la eliminación de una cuenta (ADR 0047 y 0057): un ticket no la impide. Al ejecutarla se
 * borran las capturas (los archivos y su fila) y el texto que la persona escribió (asunto, detalle y mensajes);
 * se conservan la categoría, los estados y las respuestas de soporte, sin datos identificables.
 */
final class EliminacionDeSoporte implements ImpideEliminacionPorOficina, ParticipanteDeEliminacion
{
    public function __construct(private readonly RedaccionDeAvisos $avisos, private readonly AlmacenDeMedios $almacen) {}

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function impedimentosDeOficina(int $usuarioId): array
    {
        return Ticket::query()->where('usuario_id', $usuarioId)->where('estado', '!=', EstadoTicket::Cerrado->value)->exists() ? ['ticket_abierto'] : [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $tickets = Ticket::withTrashed()->where('usuario_id', $usuarioId)->pluck('id')->all();

        if ($tickets === []) {
            return;
        }

        $this->avisos->delRecurso('ticket', array_map(intval(...), $tickets));

        AdjuntoDeTicket::withTrashed()->whereIn('ticket_id', $tickets)->get()->each(function (AdjuntoDeTicket $adjunto): void {
            $this->almacen->borrar($adjunto->archivo);
        });

        DB::transaction(function () use ($tickets, $usuarioId): void {
            $borrado = __('seguridad.eliminacion.mensaje_borrado');

            DB::table((new AdjuntoDeTicket)->getTable())->whereIn('ticket_id', $tickets)->update(['archivo' => '', 'deleted_at' => now()]);
            DB::table((new MensajeDeTicket)->getTable())->whereIn('ticket_id', $tickets)->where('autor_usuario_id', $usuarioId)->update(['texto' => $borrado]);
            DB::table((new Ticket)->getTable())->whereIn('id', $tickets)->update(['asunto' => $borrado, 'detalle' => $borrado, 'version_app' => null]);
        });
    }
}
