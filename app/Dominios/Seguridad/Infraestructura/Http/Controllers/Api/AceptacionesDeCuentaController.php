<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\AceptarDocumentosLegalesRequest;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Re-aceptación de los documentos legales por una cuenta con sesión (ADR 0077): cuando la versión vigente de los términos o
 * de la privacidad es más nueva que la última que la cuenta aceptó (o nunca aceptó), la sesión trae `legal_pendiente` y la
 * app pide aceptar antes de seguir. Adaptador delgado: la regla vive en {@see AceptacionesLegales}.
 */
#[OA\Schema(
    schema: 'LegalPendiente',
    title: 'Documentos legales pendientes de aceptar',
    description: 'Solo los documentos que la cuenta todavía no aceptó en su versión vigente (ADR 0077). En la sesión (`/api/auth/token`, `/api/auth/sesion`, `/api/auth/renovar`) el campo `legal_pendiente` es este objeto o `null` si la cuenta está al día; la API siempre lo envía.',
    properties: [
        new OA\Property(property: 'terminos', description: 'Presente solo si los términos están pendientes.', required: ['version', 'url'], properties: [
            new OA\Property(property: 'version', type: 'string', example: '2026-6'),
            new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://drones.agrocom.com.bo/terminos'),
        ], type: 'object'),
        new OA\Property(property: 'privacidad', description: 'Presente solo si la privacidad está pendiente.', required: ['version', 'url'], properties: [
            new OA\Property(property: 'version', type: 'string', example: '2026-7'),
            new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://drones.agrocom.com.bo/privacidad'),
        ], type: 'object'),
    ],
    type: 'object',
)]
final class AceptacionesDeCuentaController
{
    public function __construct(private readonly AceptacionesLegales $aceptaciones) {}

    #[OA\Post(
        path: '/api/cuenta/aceptaciones',
        operationId: 'aceptarDocumentosLegales',
        description: 'La cuenta con sesión acepta las versiones vigentes de los términos y de la privacidad que la app le mostró (las de `legal_pendiente` o las de `GET /api/legal/vigentes`). '
            .'Si las dos coinciden con las vigentes, guarda la constancia (una fila por documento pendiente, con fecha, app y dispositivo) y responde la cuenta al día; repetirlo no duplica nada. '
            .'Si alguna no coincide, `422` con `codigo: version_legal_desactualizada` y las versiones vigentes: la app recarga los textos. No aplica a una cuenta con la eliminación pedida (`403 cuenta_en_eliminacion`). Límite de 10 por minuto.',
        summary: 'Acepta las versiones vigentes de los documentos legales',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['terminos_version', 'privacidad_version'],
                properties: [
                    new OA\Property(property: 'terminos_version', description: 'Versión de los términos que la app mostró.', type: 'string', example: '2026-6'),
                    new OA\Property(property: 'privacidad_version', description: 'Versión de la política de privacidad que la app mostró.', type: 'string', example: '2026-7'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Legal'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Aceptación guardada; la cuenta quedó al día.',
                content: new OA\JsonContent(
                    required: ['legal_pendiente'],
                    properties: [new OA\Property(property: 'legal_pendiente', description: 'Siempre `null`: la cuenta está al día.', type: 'object', nullable: true, example: null)],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente, revocado o caducado.'),
            new OA\Response(response: 422, description: 'Faltan las versiones, o alguna no es la vigente (`codigo: version_legal_desactualizada`, con los campos en `errors` y las `vigentes`).', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: '#/components/schemas/ErrorValidacion'), new OA\Schema(ref: '#/components/schemas/VersionLegalDesactualizada')])),
            new OA\Response(response: 429, description: 'Más de 10 intentos por minuto; reintentar tras `Retry-After` segundos.'),
        ],
    )]
    public function store(AceptarDocumentosLegalesRequest $request): JsonResponse
    {
        /** @var SecUser $usuario */
        $usuario = $request->user();
        /** @var SecTokenDispositivo $token */
        $token = $usuario->currentAccessToken();

        try {
            $this->aceptaciones->aceptarVigentes(
                $usuario->id,
                (string) $request->validated('terminos_version'),
                (string) $request->validated('privacidad_version'),
                $usuario->tipo_cuenta,
                $token->uuid_dispositivo,
            );
        } catch (VersionLegalDesactualizada $excepcion) {
            return response()->json($excepcion->cuerpo(), 422);
        }

        return response()->json(['legal_pendiente' => $this->aceptaciones->pendientesDe($usuario->id)]);
    }
}
