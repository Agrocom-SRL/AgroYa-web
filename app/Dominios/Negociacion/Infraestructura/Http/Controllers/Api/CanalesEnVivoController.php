<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use OpenApi\Attributes as OA;

/** Firma de la suscripción a los canales privados del socket: la regla vive en `AutorizarCanalEnVivo`. */
final class CanalesEnVivoController
{
    #[OA\Post(
        path: '/api/broadcasting/auth',
        operationId: 'autorizarCanalEnVivo',
        description: 'Autoriza la suscripción de la cuenta a un canal privado del socket (`private-usuario.{id}`, `private-solicitud.{id}`, `private-conversacion.{solicitudId}.{proveedorId}`) y devuelve la firma. Un canal ajeno, inexistente o sin permiso responde el mismo 403, sin revelar si existe.',
        summary: 'Autorizar un canal del socket',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['socket_id', 'channel_name'], properties: [
            new OA\Property(property: 'socket_id', type: 'string', example: '1234.5678'),
            new OA\Property(property: 'channel_name', type: 'string', example: 'private-solicitud.42'),
        ], type: 'object')),
        tags: ['Tiempo real'],
        responses: [
            new OA\Response(response: 200, description: 'Firma del canal.', content: new OA\JsonContent(required: ['auth'], properties: [
                new OA\Property(property: 'auth', type: 'string'),
            ], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no puede entrar a ese canal (ajeno, inexistente o con restricción).'),
            new OA\Response(response: 429, description: 'Demasiados intentos.'),
            new OA\Response(response: 503, description: 'El tiempo real no está disponible en este servidor (la difusión no usa Reverb): `codigo: tiempo_real_no_disponible`. La app no se suscribe y sigue con la consulta periódica.', content: new OA\JsonContent(required: ['message', 'codigo'], properties: [
                new OA\Property(property: 'message', type: 'string'),
                new OA\Property(property: 'codigo', type: 'string', example: 'tiempo_real_no_disponible'),
            ], type: 'object')),
        ],
    )]
    public function autorizar(Request $request): JsonResponse
    {
        // Con otro driver (`null`/`log`) el broadcaster firmaría cualquier canal con `200 {}`: la app creería
        // que se suscribió. Un error claro la deja con la consulta periódica.
        if (config('broadcasting.default') !== 'reverb') {
            return response()->json(['message' => 'El tiempo real no está disponible.', 'codigo' => 'tiempo_real_no_disponible'], 503);
        }

        $request->validate(['socket_id' => ['required', 'string'], 'channel_name' => ['required', 'string']]);

        // Un canal sin permiso o inexistente lanza el mismo 403 (`AccessDeniedHttpException`) del broadcaster.
        return response()->json(Broadcast::auth($request));
    }
}
