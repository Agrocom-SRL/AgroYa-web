<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RegistrarEventoDeBitacora;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Reclamos\Contratos\ReclamosDelServicio;
use App\Dominios\Soporte\Contratos\TicketsDelServicio;

/**
 * El personal lee el chat de un servicio solo cuando hay un motivo abierto sobre ESE servicio (ADR 0047, punto 16, y
 * enmienda del 2026-12-09): un reclamo abierto o en revisión, o un ticket de soporte sin cerrar que lo nombra. Sin eso no
 * hay lectura, tenga el permiso que tenga. Cada lectura deja en la bitácora quién, cuándo, qué servicio, con qué reclamo o
 * ticket y qué rango de mensajes vio; nunca el contenido. El permiso (`solicitudes.solicitud.ver_seguimiento`) lo verifica
 * el controlador antes de llegar aquí.
 */
final class LeerChatComoPersonal
{
    public function __construct(
        private readonly ReclamosDelServicio $reclamos,
        private readonly TicketsDelServicio $tickets,
        private readonly RegistrarEventoDeBitacora $bitacora,
    ) {}

    /**
     * El motivo que hoy abre el chat del servicio, o `null` si no hay ninguno. El reclamo manda sobre el ticket.
     *
     * @return array{motivo: 'reclamo'|'soporte', id: int}|null
     */
    public function acceso(int $solicitudId): ?array
    {
        $reclamo = $this->reclamos->abiertoDe($solicitudId);

        if ($reclamo !== null) {
            return ['motivo' => 'reclamo', 'id' => $reclamo];
        }

        $ticket = $this->tickets->abiertoDe($solicitudId);

        return $ticket === null ? null : ['motivo' => 'soporte', 'id' => $ticket];
    }

    /**
     * Los mensajes del chat, si hay un motivo abierto, y la constancia de la lectura. `null` si no lo hay: no se lee nada.
     *
     * @return array{motivo: 'reclamo'|'soporte', id: int, mensajes: list<array{autor_rol: string, tipo: string, texto: string, creado_en: \DateTimeInterface}>}|null
     */
    public function leer(int $solicitudId, int $lectorUsuarioId): ?array
    {
        $acceso = $this->acceso($solicitudId);

        if ($acceso === null) {
            return null;
        }

        $mensajes = Mensaje::query()->where('solicitud_id', $solicitudId)->orderBy('id')->get();

        $this->bitacora->ejecutar($lectorUsuarioId, 'sol_solicitudes_servicio', $solicitudId, AccionBitacora::Leido, [
            'lectura' => 'chat',
            'motivo' => $acceso['motivo'],
            $acceso['motivo'] === 'reclamo' ? 'reclamo_id' : 'ticket_id' => $acceso['id'],
            'mensajes' => $mensajes->count(),
            'desde_mensaje_id' => $mensajes->first()?->id,
            'hasta_mensaje_id' => $mensajes->last()?->id,
        ]);

        return [
            ...$acceso,
            'mensajes' => $mensajes->map(static fn (Mensaje $mensaje): array => [
                'autor_rol' => $mensaje->autor_rol,
                'tipo' => $mensaje->tipo,
                'texto' => $mensaje->texto,
                'creado_en' => $mensaje->created_at,
            ])->values()->all(),
        ];
    }
}
