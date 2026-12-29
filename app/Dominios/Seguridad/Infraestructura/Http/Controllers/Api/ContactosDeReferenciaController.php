<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\GestionarContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\ContactoDeReferenciaRechazado;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\GuardarContactoDeReferenciaRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\ContactoDeReferenciaResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/** `/cuenta/contactos` (ADR 0109): los contactos de referencia propios, en las dos apps. No exige la cuenta aprobada. */
#[OA\Tag(name: 'Contactos de referencia', description: 'Hasta cinco números (nombre y teléfono) de la propia cuenta. La otra parte los ve solo después de adjudicar.')]
#[OA\Schema(
    schema: 'ErrorDeContactoDeReferencia',
    required: ['message'],
    properties: [
        new OA\Property(property: 'message', type: 'string'),
        new OA\Property(property: 'codigo', description: 'Solo en el rechazo de una regla (no en la validación de campos).', type: 'string', enum: ['limite_de_contactos', 'contacto_repetido', 'contacto_no_existe']),
        new OA\Property(property: 'errors', type: 'object'),
    ],
    type: 'object',
)]
final class ContactosDeReferenciaController
{
    public function __construct(private readonly GestionarContactosDeReferencia $contactos) {}

    #[OA\Get(path: '/api/cuenta/contactos', operationId: 'listarContactosDeReferencia', summary: 'Mis contactos de referencia', security: [['tokenDispositivo' => []]], tags: ['Contactos de referencia'],
        responses: [
            new OA\Response(response: 200, description: 'Contactos, en el orden en que se agregaron.', content: new OA\JsonContent(required: ['contactos', 'maximo'], properties: [new OA\Property(property: 'contactos', type: 'array', items: new OA\Items(ref: '#/components/schemas/ContactoDeReferencia')), new OA\Property(property: 'maximo', type: 'integer', example: 5)], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
        ])]
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'contactos' => ContactoDeReferenciaResource::collection($this->contactos->listar($this->usuarioId($request))),
            'maximo' => GestionarContactosDeReferencia::MAXIMO,
        ]);
    }

    #[OA\Post(path: '/api/cuenta/contactos', operationId: 'agregarContactoDeReferencia', summary: 'Agregar un contacto de referencia', security: [['tokenDispositivo' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ContactoDeReferenciaEntrada')), tags: ['Contactos de referencia'],
        responses: [
            new OA\Response(response: 201, description: 'Contacto creado.', content: new OA\JsonContent(required: ['contacto'], properties: [new OA\Property(property: 'contacto', ref: '#/components/schemas/ContactoDeReferencia')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 422, description: 'Datos inválidos, `codigo: limite_de_contactos` (ya hay cinco) o `codigo: contacto_repetido`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeContactoDeReferencia')),
        ])]
    public function store(GuardarContactoDeReferenciaRequest $request): JsonResponse
    {
        try {
            $contacto = $this->contactos->agregar($this->usuarioId($request), $request->validated());
        } catch (ContactoDeReferenciaRechazado $rechazo) {
            return response()->json($rechazo->cuerpo(), $rechazo->estado);
        }

        return response()->json(['contacto' => new ContactoDeReferenciaResource($contacto)], 201);
    }

    #[OA\Put(path: '/api/cuenta/contactos/{id}', operationId: 'editarContactoDeReferencia', summary: 'Editar un contacto de referencia', security: [['tokenDispositivo' => []]], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ContactoDeReferenciaEntrada')), tags: ['Contactos de referencia'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Contacto actualizado.', content: new OA\JsonContent(required: ['contacto'], properties: [new OA\Property(property: 'contacto', ref: '#/components/schemas/ContactoDeReferencia')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 404, description: 'No existe o es de otra cuenta (`codigo: contacto_no_existe`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeContactoDeReferencia')),
            new OA\Response(response: 422, description: 'Datos inválidos o `codigo: contacto_repetido`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeContactoDeReferencia')),
        ])]
    public function update(GuardarContactoDeReferenciaRequest $request, int $id): JsonResponse
    {
        try {
            $contacto = $this->contactos->actualizar($this->usuarioId($request), $id, $request->validated());
        } catch (ContactoDeReferenciaRechazado $rechazo) {
            return response()->json($rechazo->cuerpo(), $rechazo->estado);
        }

        return response()->json(['contacto' => new ContactoDeReferenciaResource($contacto)]);
    }

    #[OA\Delete(path: '/api/cuenta/contactos/{id}', operationId: 'eliminarContactoDeReferencia', summary: 'Eliminar un contacto de referencia', security: [['tokenDispositivo' => []]], tags: ['Contactos de referencia'], parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 204, description: 'Eliminado.'),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 404, description: 'No existe o es de otra cuenta (`codigo: contacto_no_existe`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeContactoDeReferencia')),
        ])]
    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $this->contactos->eliminar($this->usuarioId($request), $id);
        } catch (ContactoDeReferenciaRechazado $rechazo) {
            return response()->json($rechazo->cuerpo(), $rechazo->estado);
        }

        return response()->json(null, 204);
    }

    private function usuarioId(Request $request): int
    {
        return (int) $request->user('sanctum')->getAuthIdentifier();
    }
}
