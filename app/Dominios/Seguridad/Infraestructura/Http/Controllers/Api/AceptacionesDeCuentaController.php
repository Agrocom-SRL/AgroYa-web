<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Infraestructura\Http\Requests\AceptarDocumentosLegalesRequest;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Hasta el 2026-12-22 esta ruta guardaba la re-aceptación de los documentos legales por una cuenta con sesión (ADR 0077).
 * Decisión del dueño de esa fecha: la aceptación por cuenta se retiró por completo (no se exige, no se guarda, no se
 * muestra en el panel). La ruta se conserva, sin hacer nada, para que una app instalada que todavía la llame no reciba
 * un error: siempre responde `200` con `legal_pendiente: null`.
 */
#[OA\Schema(
    schema: 'LegalPendiente',
    title: 'Documentos legales pendientes de aceptar',
    description: 'Solo los documentos que la cuenta todavía no aceptó en su versión vigente (ADR 0077). En la sesión (`/api/auth/token`, `/api/auth/sesion`, `/api/auth/renovar`) el campo `legal_pendiente` es este objeto o `null` si la cuenta está al día; la API siempre lo envía.',
    properties: [
        new OA\Property(property: 'terminos', description: 'Presente solo si los términos están pendientes.', required: ['version', 'url'], properties: [
            new OA\Property(property: 'version', type: 'string', example: '2026-6'),
            new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://app.agroya.com.bo/terminos'),
        ], type: 'object'),
        new OA\Property(property: 'privacidad', description: 'Presente solo si la privacidad está pendiente.', required: ['version', 'url'], properties: [
            new OA\Property(property: 'version', type: 'string', example: '2026-7'),
            new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://app.agroya.com.bo/privacidad'),
        ], type: 'object'),
    ],
    type: 'object',
)]
final class AceptacionesDeCuentaController
{
    #[OA\Post(
        path: '/api/cuenta/aceptaciones',
        operationId: 'aceptarDocumentosLegales',
        description: 'Retirada (2026-12-22): la aceptación de los documentos legales por cuenta ya no existe (no se exige al registrar ni se guarda). '
            .'La ruta se conserva sin hacer nada, para que una app instalada que todavía la llame no reciba un error: siempre responde `200` con `legal_pendiente: null`. Límite de 10 por minuto.',
        summary: 'Retirada: no hace nada, responde la cuenta al día',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'terminos_version', description: 'Se ignora.', type: 'string', example: '2026-6'),
                    new OA\Property(property: 'privacidad_version', description: 'Se ignora.', type: 'string', example: '2026-7'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Legal'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Siempre: no hace nada.',
                content: new OA\JsonContent(
                    required: ['legal_pendiente'],
                    properties: [new OA\Property(property: 'legal_pendiente', description: 'Siempre `null`.', type: 'object', nullable: true, example: null)],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente, revocado o caducado.'),
            new OA\Response(response: 429, description: 'Más de 10 intentos por minuto; reintentar tras `Retry-After` segundos.'),
        ],
    )]
    public function store(AceptarDocumentosLegalesRequest $request): JsonResponse
    {
        return response()->json(['legal_pendiente' => null]);
    }
}
