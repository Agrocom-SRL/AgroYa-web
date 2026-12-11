<?php

namespace App\Dominios\Notificaciones\Infraestructura;

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Notificaciones\Infraestructura\Broadcast\CuentaActualizada;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Oyente del cambio de estado de una cuenta de app (ya despachado tras confirmar la transacción): lo anuncia en vivo por el canal privado de
 * la cuenta. Es secundario: si el servidor de tiempo real falla, el cambio ya quedó guardado y la app lo ve al releer sus datos.
 */
final class EmitirCuentaActualizada
{
    public function handle(EstadoDeCuentaCambio $hecho): void
    {
        try {
            event(new CuentaActualizada($hecho->usuarioId, $hecho->motivo, $hecho->estado, $hecho->enEspera, $hecho->documentosCompletos, Carbon::now('UTC')->toIso8601String()));
        } catch (Throwable $excepcion) {
            report($excepcion);
        }
    }
}
