<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Seguridad\Infraestructura\Whatsapp\ProcesarMensajeDeVerificacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OpenApi\Attributes as OA;

/**
 * Webhook de la Cloud API de WhatsApp (ADR 0071). Lo llama Meta, no la app: `GET` para verificar el webhook al registrarlo
 * y `POST` con los mensajes entrantes, firmado con `X-Hub-Signature-256`. Responde `200` enseguida y encola cada mensaje.
 */
final class WebhookDeWhatsappController
{
    #[OA\Get(
        path: '/api/webhooks/whatsapp',
        operationId: 'verificarWebhookDeWhatsapp',
        description: 'Lo llama Meta al registrar el webhook (no la app): con `hub.mode=subscribe` y `hub.verify_token` igual a `WHATSAPP_VERIFY_TOKEN` devuelve `hub.challenge` como texto. Cualquier otro caso responde 403.',
        summary: 'Verificación del webhook de WhatsApp (Meta)',
        tags: ['Seguridad'],
        parameters: [
            new OA\Parameter(name: 'hub.mode', in: 'query', required: true, schema: new OA\Schema(type: 'string', example: 'subscribe')),
            new OA\Parameter(name: 'hub.verify_token', in: 'query', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'hub.challenge', in: 'query', required: true, schema: new OA\Schema(type: 'string', example: '1158201444')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'El `hub.challenge` en texto plano.', content: new OA\MediaType(mediaType: 'text/plain', schema: new OA\Schema(type: 'string'))),
            new OA\Response(response: 403, description: 'Modo o token incorrectos.'),
        ],
    )]
    public function verificar(Request $request): Response
    {
        $esperado = (string) app(LecturaConfiguracion::class)->valor('integraciones.whatsapp_verify_token');
        $recibido = (string) $request->query('hub_verify_token', '');

        if ($esperado === '' || $request->query('hub_mode') !== 'subscribe' || ! hash_equals($esperado, $recibido)) {
            return response('', 403);
        }

        return response((string) $request->query('hub_challenge', ''), 200, ['Content-Type' => 'text/plain']);
    }

    #[OA\Post(
        path: '/api/webhooks/whatsapp',
        operationId: 'recibirMensajesDeWhatsapp',
        description: 'Lo llama Meta (no la app) con los mensajes que las personas envían al número de la empresa. Exige la firma `X-Hub-Signature-256` (HMAC SHA-256 del cuerpo con `WHATSAPP_APP_SECRET`); sin firma válida, 403. De cada mensaje de texto se toma el remitente y el código de 6 dígitos y se encola; el servidor comprueba que el remitente sea el número declarado. Idempotente por id de mensaje. No se guarda el texto.',
        summary: 'Mensajes entrantes de WhatsApp (Meta)',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 200, description: 'Recibido (se procesa aparte).'),
            new OA\Response(response: 403, description: 'Firma ausente o inválida.'),
        ],
    )]
    public function recibir(Request $request): JsonResponse
    {
        if (! $this->firmaValida($request)) {
            return response()->json(['message' => __('seguridad.verificacion_whatsapp.firma_invalida')], 403);
        }

        foreach ($this->mensajes($request->json()->all()) as $mensaje) {
            // Un mensaje sin código no es de la verificación: no se encola ni se responde.
            if ($mensaje['codigo'] === null) {
                continue;
            }

            ProcesarMensajeDeVerificacion::dispatch($mensaje['id'], $mensaje['from'], $mensaje['codigo']);
        }

        return response()->json(['recibido' => true]);
    }

    /** Sin secreto configurado se rechaza todo: nunca se confía en un webhook sin firma. */
    private function firmaValida(Request $request): bool
    {
        $secreto = (string) app(LecturaConfiguracion::class)->valor('integraciones.whatsapp_app_secret');
        $cabecera = (string) $request->header('X-Hub-Signature-256', '');

        if ($secreto === '' || ! str_starts_with($cabecera, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secreto), $cabecera);
    }

    /**
     * Los mensajes de texto del sobre de Meta (`entry[].changes[].value.messages[]`), ya reducidos a lo mínimo: el texto
     * completo no sale de esta función, solo el código de 6 dígitos que contiene.
     *
     * @param  array<string, mixed>  $carga
     * @return list<array{id: string, from: string, codigo: ?string}>
     */
    private function mensajes(array $carga): array
    {
        $mensajes = [];

        foreach ((array) ($carga['entry'] ?? []) as $entrada) {
            foreach ((array) (is_array($entrada) ? ($entrada['changes'] ?? []) : []) as $cambio) {
                foreach ((array) (is_array($cambio) ? ($cambio['value']['messages'] ?? []) : []) as $mensaje) {
                    if (! is_array($mensaje) || ! is_string($mensaje['id'] ?? null) || ! is_string($mensaje['from'] ?? null) || ($mensaje['type'] ?? null) !== 'text') {
                        continue;
                    }

                    $texto = is_string($mensaje['text']['body'] ?? null) ? $mensaje['text']['body'] : '';

                    $mensajes[] = [
                        'id' => $mensaje['id'],
                        'from' => $mensaje['from'],
                        'codigo' => preg_match('/(?<!\d)(\d{6})(?!\d)/', $texto, $coincidencia) === 1 ? $coincidencia[1] : null,
                    ];
                }
            }
        }

        return $mensajes;
    }
}
