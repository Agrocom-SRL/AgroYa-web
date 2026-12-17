<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;

/**
 * Confirmar un código prueba la posesión del correo (ADR 0046, puntos 27 y 29; ADR 0089): marca `email_verificado_en`
 * si todavía no estaba. No guarda la cuenta:
 * la guarda quien llama, junto con su propio cambio.
 */
final class MarcarCanalVerificado
{
    public function ejecutar(SecUser $usuario, CanalDeCodigo $canal): void
    {
        $usuario->email_verificado_en ??= now();

        $usuario->save();
    }
}
