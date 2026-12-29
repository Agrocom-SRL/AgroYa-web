<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\AceptarDocumentosLegalesRequest;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Aceptación única de los términos y la privacidad por una cuenta con sesión (ADR 0108): la que creó la oficina la hace en
 * su primer ingreso y no se le vuelve a pedir. Adaptador delgado: la regla vive en {@see AceptacionesLegales}.
 */
#[OA\Schema(
    schema: 'LegalPendiente',
    title: 'Documentos legales pendientes de aceptar',
    description: 'Los documentos que la cuenta debe aceptar en su primer ingreso (ADR 0108). Solo lo traen las cuentas que creó la oficina o el titular de un proveedor y que nunca aceptaron; al aceptar pasa a `null` para siempre, aunque los documentos cambien. Quien se registró en la app siempre recibe `null`. La API siempre envía el campo `legal_pendiente` en la sesión (`/api/sesion/por-celular`, `/api/auth/sesion`, `/api/auth/renovar`). Mientras esté pendiente, publicar, negociar, escribir y subir fotos o documentos responden `403` con `codigo: aceptacion_pendiente` y este mismo objeto en `legal_pendiente`.',
    properties: [
        new OA\Property(property: 'terminos', description: 'Los términos vigentes.', required: ['version', 'url'], properties: [
            new OA\Property(property: 'version', type: 'string', example: '2026-6'),
            new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://app.agroya.com.bo/terminos'),
        ], type: 'object'),
        new OA\Property(property: 'privacidad', description: 'La política de privacidad vigente.', required: ['version', 'url'], properties: [
            new OA\Property(property: 'version', type: 'string', example: '2026-7'),
            new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://app.agroya.com.bo/privacidad'),
        ], type: 'object'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'AceptacionPendiente',
    title: 'Aceptación de los documentos legales pendiente',
    description: 'Cuerpo del `403 aceptacion_pendiente` (ADR 0108): la cuenta la creó la oficina y todavía no aceptó los términos ni la privacidad.',
    required: ['message', 'codigo', 'legal_pendiente'],
    properties: [
        new OA\Property(property: 'message', type: 'string'),
        new OA\Property(property: 'codigo', type: 'string', enum: ['aceptacion_pendiente']),
        new OA\Property(property: 'legal_pendiente', ref: '#/components/schemas/LegalPendiente'),
    ],
    type: 'object',
)]
final class AceptacionesDeCuentaController
{
    public function __construct(private readonly AceptacionesLegales $aceptaciones) {}

    #[OA\Post(
        path: '/api/cuenta/aceptaciones',
        operationId: 'aceptarDocumentosLegales',
        description: 'La cuenta que creó la oficina acepta en su primer ingreso las versiones vigentes de los términos y de la privacidad que la app le mostró (las de `legal_pendiente`). '
            .'Se guarda la versión y la fecha, una sola vez: no se vuelve a pedir aunque los documentos cambien. Si la cuenta no debe nada, no hace nada y responde `200`. '
            .'Si falta una versión o no es la vigente, `422` con `codigo: version_legal_desactualizada` y las vigentes: la app recarga los textos. Límite de 10 por minuto.',
        summary: 'Acepta los términos y la privacidad, una sola vez',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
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
                description: 'La cuenta quedó al día (o ya lo estaba).',
                content: new OA\JsonContent(
                    required: ['legal_pendiente'],
                    properties: [new OA\Property(property: 'legal_pendiente', description: 'Siempre `null`: la cuenta no debe nada.', type: 'object', nullable: true, example: null)],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente, revocado o caducado.'),
            new OA\Response(response: 422, description: 'Falta una versión o no es la vigente (`codigo: version_legal_desactualizada`, con los campos en `errors` y las `vigentes`).', content: new OA\JsonContent(ref: '#/components/schemas/VersionLegalDesactualizada')),
            new OA\Response(response: 429, description: 'Más de 10 intentos por minuto; reintentar tras `Retry-After` segundos.'),
        ],
    )]
    public function store(AceptarDocumentosLegalesRequest $request): JsonResponse
    {
        /** @var SecUser $usuario */
        $usuario = $request->user();

        try {
            $this->aceptaciones->aceptar($usuario->id, $usuario->tipo_cuenta, $request->validated('terminos_version'), $request->validated('privacidad_version'));
        } catch (VersionLegalDesactualizada $excepcion) {
            return response()->json($excepcion->cuerpo(), 422);
        }

        return response()->json(['legal_pendiente' => $this->aceptaciones->pendientesDe($usuario->id)]);
    }
}
