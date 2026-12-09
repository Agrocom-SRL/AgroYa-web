<?php

namespace App\Dominios\Notificaciones\Contratos;

use App\Dominios\Notificaciones\Dominio\MensajePush;

/**
 * El envío de un aviso al sistema operativo (FCM para Android e iOS, ADR 0059). Sin credencial configurada, la
 * implementación vigente no envía y el aviso vive en `GET /api/notificaciones`.
 */
interface EnviadorDePush
{
    /**
     * @param  list<string>  $tokens  tokens activos de la cuenta destinataria
     * @return list<string> los tokens que el proveedor dio por inválidos (la app se desinstaló o se rotó el token): se borran
     */
    public function enviar(array $tokens, MensajePush $mensaje): array;
}
