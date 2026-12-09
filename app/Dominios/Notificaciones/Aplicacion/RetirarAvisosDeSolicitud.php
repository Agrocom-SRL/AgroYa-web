<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;

/**
 * Retira de la bandeja de todas las cuentas el aviso «nueva solicitud abierta» de una solicitud que ya no se puede ofertar.
 * Solo ese tipo: los avisos de la negociación (ofertas, adjudicación, cierre, calificación) son historial de quien participó.
 *
 * Es una baja lógica (soft delete, invariante 8) en una sola consulta por lote; por eso no pasa fila por fila por la bitácora.
 * Si la solicitud se relanza, sus avisos nuevos son filas nuevas (otra `clave_evento`): lo retirado no revive.
 */
final class RetirarAvisosDeSolicitud
{
    /** Estados en que la solicitud todavía se puede ofertar (o aún no se publicó): ahí no se retira nada. */
    private const array OFERTABLES = ['borrador', 'abierta', 'con_ofertas'];

    /** @return list<int> cuentas a las que se les retiró al menos un aviso */
    public function ejecutar(int $solicitudId, string $estado): array
    {
        if (in_array($estado, self::OFERTABLES, true)) {
            return [];
        }

        $consulta = fn () => Notificacion::query()
            ->where('tipo', TipoNotificacion::NuevaSolicitudAbierta->value)
            ->where('recurso_tipo', RecursoNotificable::Solicitud->value)
            ->where('recurso_id', $solicitudId);

        /** @var list<int> $usuarios */
        $usuarios = $consulta()->distinct()->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all();

        if ($usuarios === []) {
            return [];
        }

        $consulta()->delete();

        return $usuarios;
    }
}
