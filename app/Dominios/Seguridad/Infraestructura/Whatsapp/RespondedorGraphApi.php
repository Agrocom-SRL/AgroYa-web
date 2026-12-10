<?php

namespace App\Dominios\Seguridad\Infraestructura\Whatsapp;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use Illuminate\Support\Facades\Http;

/**
 * Responde por la Graph API de la Cloud API de WhatsApp: `POST /{phone_number_id}/messages` con el token del usuario del
 * sistema. Sin `WHATSAPP_PHONE_NUMBER_ID` o `WHATSAPP_TOKEN` no hace nada (la verificación no depende de la respuesta).
 */
final class RespondedorGraphApi implements RespondedorDeWhatsapp
{
    public function responder(string $destino, string $texto): void
    {
        $idNumero = (string) app(LecturaConfiguracion::class)->valor('integraciones.whatsapp_phone_number_id');
        $token = (string) app(LecturaConfiguracion::class)->valor('integraciones.whatsapp_token');

        if ($idNumero === '' || $token === '') {
            return;
        }

        Http::withToken($token)
            ->timeout(8)
            ->acceptJson()
            ->post('https://graph.facebook.com/'.config('verificacion.whatsapp.graph_version', 'v21.0').'/'.$idNumero.'/messages', [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => ltrim($destino, '+'),
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => $texto],
            ])
            ->throw();
    }
}
