<?php

namespace App\Dominios\Notificaciones\Infraestructura;

use App\Dominios\Notificaciones\Contratos\EnviadorDePush;
use App\Dominios\Notificaciones\Dominio\MensajePush;
use Illuminate\Support\Facades\Log;

/**
 * Sin credencial de FCM (local, CI): no envía y lo deja registrado sin datos sensibles (solo el canal y cuántos
 * aparatos habría avisado; nunca tokens ni texto).
 */
final class EnviadorDePushNulo implements EnviadorDePush
{
    public function enviar(array $tokens, MensajePush $mensaje): array
    {
        Log::debug('Push omitido: FCM sin credencial configurada.', ['canal' => $mensaje->canal->value, 'aparatos' => count($tokens)]);

        return [];
    }
}
