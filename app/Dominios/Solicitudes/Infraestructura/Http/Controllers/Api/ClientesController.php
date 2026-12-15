<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\ClienteResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Perfil propio del cliente (especificación §10.1). El registro va por `POST /api/clientes/registro-por-celular`
 * (ADR 0082, etapa 3).
 */
#[OA\Tag(
    name: 'Clientes',
    description: 'Registro y perfil del cliente del marketplace, que solicita el servicio y califica al proveedor (ADR 0027).',
)]
final class ClientesController
{
    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
    ) {}

    #[OA\Get(
        path: '/api/clientes/mi',
        operationId: 'verMiCliente',
        description: 'La ficha del cliente de la cuenta del token. El alcance sale de la cuenta autenticada, nunca de un id del request.',
        summary: 'Mi perfil de cliente',
        security: [['tokenDispositivo' => []]],
        tags: ['Clientes'],
        responses: [
            new OA\Response(response: 200, description: 'Perfil del cliente.', content: new OA\JsonContent(required: ['cliente'], properties: [new OA\Property(property: 'cliente', ref: '#/components/schemas/Cliente')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'La cuenta no tiene ficha de cliente.'),
        ],
    )]
    public function show(Request $request): JsonResponse
    {
        abort_unless($this->identidad->tienePermiso($request, 'solicitudes.cliente.gestionar'), 403, __('aprobacion.errores.sin_permiso'));

        $cliente = Cliente::query()->with('contactos')->where('usuario_id', (int) Auth::guard('sanctum')->id())->first();

        abort_if($cliente === null, 404, __('solicitudes.errores.sin_cliente'));

        return response()->json(['cliente' => new ClienteResource($cliente)]);
    }
}
