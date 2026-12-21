<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\PreferenciasDeApp;
use App\Dominios\Seguridad\Dominio\TemaPreferencia;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\GuardarPreferenciasDeAppRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Tema, idioma y canales del aviso (sonido y vibración) de la app, guardados en el servidor (ADR 0099 §C y punto 5,
 * decisión del dueño noche del 2026-12-21). El alcance sale del token: cada cuenta lee y escribe solo lo suyo.
 */
#[OA\Schema(
    schema: 'PreferenciasDeApp',
    title: 'Tema, idioma y canales del aviso de la app',
    required: ['tema', 'idioma', 'canales'],
    properties: [
        new OA\Property(property: 'tema', description: 'Tema de color de la app. Sin nada guardado, `claro`.', type: 'string', enum: ['claro', 'oscuro'], example: 'oscuro'),
        new OA\Property(property: 'idioma', description: 'Idioma de la app. Por ahora solo `es`.', type: 'string', enum: ['es'], example: 'es'),
        new OA\Property(property: 'canales', description: 'Canales del aviso (ADR 0099 punto 5 bis). Sin nada guardado, los dos `true`.', required: ['sonido', 'vibracion'], properties: [
            new OA\Property(property: 'sonido', description: 'El push suena.', type: 'boolean', example: true),
            new OA\Property(property: 'vibracion', description: 'El push vibra (según lo que el sistema operativo permita por canal).', type: 'boolean', example: true),
        ], type: 'object'),
    ],
    type: 'object',
)]
final class PreferenciasDeAppController
{
    public function __construct(private readonly PreferenciasDeApp $preferencias) {}

    #[OA\Get(
        path: '/api/preferencias/app',
        operationId: 'verPreferenciasDeApp',
        description: 'El tema, el idioma y los canales del aviso (sonido y vibración) de la app de la cuenta del token, guardados en el servidor para que valgan en cualquier teléfono.',
        summary: 'Mi tema, idioma y canales del aviso',
        security: [['tokenDispositivo' => []]],
        tags: ['Preferencias'],
        responses: [
            new OA\Response(response: 200, description: 'Tema, idioma y canales.', content: new OA\JsonContent(required: ['preferencias'], properties: [new OA\Property(property: 'preferencias', ref: '#/components/schemas/PreferenciasDeApp')], type: 'object')),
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
        description: 'Guarda el tema, el idioma y/o los canales del aviso; lo que no se envía conserva su valor. `canales` es parcial: se puede enviar solo `sonido` o solo `vibracion`.',
        summary: 'Guardar mi tema, idioma y canales del aviso',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'tema', type: 'string', enum: ['claro', 'oscuro']),
            new OA\Property(property: 'idioma', type: 'string', enum: ['es']),
            new OA\Property(property: 'canales', properties: [
                new OA\Property(property: 'sonido', type: 'boolean'),
                new OA\Property(property: 'vibracion', type: 'boolean'),
            ], type: 'object'),
        ], type: 'object')),
        tags: ['Preferencias'],
        responses: [
            new OA\Response(response: 200, description: 'Tema, idioma y canales guardados.', content: new OA\JsonContent(required: ['preferencias'], properties: [new OA\Property(property: 'preferencias', ref: '#/components/schemas/PreferenciasDeApp')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 422, description: 'Tema, idioma o canal no admitidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function update(GuardarPreferenciasDeAppRequest $request): JsonResponse
    {
        $tema = $request->validated('tema');
        $idioma = $request->validated('idioma');
        $canales = $request->validated('canales');

        return response()->json(['preferencias' => $this->preferencias->guardar(
            $this->usuarioId(),
            is_string($tema) ? TemaPreferencia::from($tema) : null,
            is_string($idioma) ? $idioma : null,
            is_array($canales) ? array_map(boolval(...), $canales) : null,
        )]);
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }
}
