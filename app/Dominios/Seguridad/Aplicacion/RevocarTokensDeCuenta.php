<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;

/**
 * Revoca todos los tokens de dispositivo de una cuenta (borrado lógico, como {@see RevocarTokenDispositivo}): al pedir
 * la eliminación (ADR 0047) y al rehacer una cuenta de demostración.
 */
final class RevocarTokensDeCuenta
{
    public function ejecutar(SecUser $usuario): int
    {
        $revocados = 0;

        SecTokenDispositivo::query()
            ->where('usuario_id', $usuario->id)
            ->get()
            ->each(function (SecTokenDispositivo $token) use ($usuario, &$revocados): void {
                $token->updated_by = $usuario->id;
                $token->save();
                $token->delete();
                $revocados++;
            });

        return $revocados;
    }
}
