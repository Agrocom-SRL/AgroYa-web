<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Notificaciones\Dominio\CanalPush;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;
use Carbon\CarbonImmutable;

/**
 * «Marcar todas como leídas» de la campana: solo los avisos de la cuenta que
 * lo pide. Se recorre fila por fila y no con un `update()` masivo, para que cada
 * cambio pase por la autoría y la bitácora (invariantes 8 y 9): un `update()` de
 * query builder no dispara los eventos de Eloquent.
 */
final class MarcarTodasLeidas
{
    /**
     * @param  CanalPush|null  $canal  si viene, solo los avisos de ese canal
     * @return int cantidad de avisos que estaban sin leer
     */
    public function ejecutar(int $usuarioId, ?CanalPush $canal = null): int
    {
        $marcadas = 0;
        $consulta = Notificacion::query()->deUsuario($usuarioId)->sinLeer();

        if ($canal !== null) {
            $tipos = array_values(array_map(
                static fn (TipoNotificacion $tipo): string => $tipo->value,
                array_filter(TipoNotificacion::cases(), static fn (TipoNotificacion $tipo): bool => CanalPush::deTipo($tipo) === $canal),
            ));
            $consulta->whereIn('tipo', $tipos);
        }

        foreach ($consulta->get() as $notificacion) {
            $notificacion->leida_en = CarbonImmutable::now();
            $notificacion->save();
            $marcadas++;
        }

        return $marcadas;
    }
}
