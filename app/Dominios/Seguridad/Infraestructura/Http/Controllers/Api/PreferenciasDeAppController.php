<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\PreferenciasDeApp;
use App\Dominios\Seguridad\Dominio\TemaPreferencia;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\GuardarPreferenciasDeAppRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Tema e idioma de la app, guardados en el servidor (ADR 0099 §C). El alcance sale del token: cada cuenta lee y escribe solo
 * lo suyo.
 */
#[OA\Schema(
    schema: 'PreferenciasDeApp',
    title: 'Tema e idioma de la app',
    required: ['tema', 'idioma'],
    properties: [
        new OA\Property(property: 'tema', description: 'Tema de color de la app. Sin nada guardado, `claro`.', type: 'string', enum: ['claro', 'oscuro'], example: 'oscuro'),
        new OA\Property(property: 'idioma', description: 'Idioma de la app. Por ahora solo `es`.', type: 'string', enum: ['es'], example: 'es'),
    ],
    type: 'object',
)]
final class PreferenciasDeAppController
{
    public function __construct(private readonly PreferenciasDeApp $preferencias) {}

    #[OA\Get(
        path: '/api/preferencias/app',
        operationId: 'verPreferenciasDeApp',
        description: 'El tema y el idioma de la app de la cuenta del token, guardados en el servidor para que valgan en cualquier teléfono.',
        summary: 'Mi tema e idioma',
        security: [['tokenDispositivo' => []]],
        tags: ['Preferencias'],
        responses: [
            new OA\Response(response: 200, description: 'Tema e idioma.', content: new OA\JsonContent(required: ['preferencias'], properties: [new OA\Property(property: 'preferencias', ref: '#/components/schemas/PreferenciasDeApp')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
        ],
    )]
    public function show(): JsonResponse
    {
        return response()->json(['preferencias' => $this->preferencias->de($this->usuarioId())]);
    }

    #[OA\Put(
        path: '/api/preferencias/app',
        operationId: 'guardarPreferenciasDeApp',
        description: 'Guarda el tema y/o el idioma de la app; lo que no se envía conserva su valor.',
        summary: 'Guardar mi tema e idioma',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'tema', type: 'string', enum: ['claro', 'oscuro']),
            new OA\Property(property: 'idioma', type: 'string', enum: ['es']),
        ], type: 'object')),
        tags: ['Preferencias'],
        responses: [
            new OA\Response(response: 200, description: 'Tema e idioma guardados.', content: new OA\JsonContent(required: ['preferencias'], properties: [new OA\Property(property: 'preferencias', ref: '#/components/schemas/PreferenciasDeApp')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 422, description: 'Tema o idioma no admitidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function update(GuardarPreferenciasDeAppRequest $request): JsonResponse
    {
        $tema = $request->validated('tema');
        $idioma = $request->validated('idioma');

        return response()->json(['preferencias' => $this->preferencias->guardar(
            $this->usuarioId(),
            is_string($tema) ? TemaPreferencia::from($tema) : null,
            is_string($idioma) ? $idioma : null,
        )]);
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }
}
