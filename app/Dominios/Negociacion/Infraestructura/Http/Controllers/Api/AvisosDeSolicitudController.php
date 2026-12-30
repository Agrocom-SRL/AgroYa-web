<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Negociacion\Aplicacion\OleadasDeAvisos;
use App\Dominios\Negociacion\Aplicacion\RegistroDeAvisos;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\AvisoDeSolicitud;
use App\Dominios\Negociacion\Infraestructura\Http\RespuestaDeNegociacion;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Acuses del aviso de «nueva solicitud» que hace el operador: llegó a la app, lo abrió o lo omitió (ADR 0099, B).
 * Solo sobre sus propios avisos; el de otra cuenta responde 404. Ofertar lo marca el propio flujo de ofertas.
 */
#[OA\Tag(name: 'Avisos de solicitud', description: 'Registro de cada aviso de nueva solicitud: entrega, visto y «Omitir». Las marcas de fecha se escriben solo la primera vez.')]
#[OA\Schema(
    schema: 'AvisoDeSolicitud',
    title: 'Aviso de solicitud',
    required: ['solicitud_id', 'ciclo', 'paso', 'avisado_en', 'entregado_en', 'visto_en', 'respondido_en', 'resultado'],
    properties: [
        new OA\Property(property: 'solicitud_id', type: 'integer'),
        new OA\Property(property: 'ciclo', description: 'Cuántas veces se avisó esta solicitud a la cuenta; 1 es el primer aviso.', type: 'integer', example: 1),
        new OA\Property(property: 'paso', description: 'Escalón de la escalera de oleadas en que se avisó; hoy siempre 1.', type: 'integer', example: 1),
        new OA\Property(property: 'avisado_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'entregado_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'visto_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'respondido_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'resultado', type: 'string', enum: ['pendiente', 'oferto', 'omitio', 'en_visto']),
    ],
    type: 'object',
)]
final class AvisosDeSolicitudController
{
    use ActuaDeLaCuenta;

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly RegistroDeAvisos $avisos,
        private readonly OleadasDeAvisos $oleadas,
    ) {}

    #[OA\Post(
        path: '/api/solicitudes/{id}/aviso/entregado',
        operationId: 'acusarEntregaDeAviso',
        description: 'La app avisa que recibió el aviso de la solicitud. Marca `entregado_en` solo la primera vez; repetirlo no cambia nada.',
        summary: 'Acusar que el aviso llegó',
        security: [['tokenDispositivo' => []]],
        tags: ['Avisos de solicitud'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El aviso con su estado actual.', content: new OA\JsonContent(required: ['aviso'], properties: [new OA\Property(property: 'aviso', ref: '#/components/schemas/AvisoDeSolicitud')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor.'),
            new OA\Response(response: 404, description: 'La cuenta no recibió un aviso de esa solicitud (`aviso_ajeno`).'),
        ],
    )]
    public function entregado(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.oferta.proveedor');

        try {
            $aviso = $this->avisos->entregado($this->usuarioId(), $id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['aviso' => self::presentar($aviso)]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/aviso/visto',
        operationId: 'acusarVistoDeAviso',
        description: 'El operador abrió el aviso. Marca `visto_en` solo la primera vez (y `entregado_en` si faltaba); no cambia el resultado.',
        summary: 'Acusar que el operador vio el aviso',
        security: [['tokenDispositivo' => []]],
        tags: ['Avisos de solicitud'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El aviso con su estado actual.', content: new OA\JsonContent(required: ['aviso'], properties: [new OA\Property(property: 'aviso', ref: '#/components/schemas/AvisoDeSolicitud')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor.'),
            new OA\Response(response: 404, description: 'La cuenta no recibió un aviso de esa solicitud (`aviso_ajeno`).'),
        ],
    )]
    public function visto(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.oferta.proveedor');

        try {
            $aviso = $this->avisos->visto($this->usuarioId(), $id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['aviso' => self::presentar($aviso)]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/aviso/omitir',
        operationId: 'omitirAviso',
        description: 'El operador descarta la solicitud: el resultado pasa a `omitio` y `respondido_en` a ahora. Repetirlo no cambia nada. Si ya ofertó responde 409 `aviso_ya_ofertado`.',
        summary: 'Omitir la solicitud',
        security: [['tokenDispositivo' => []]],
        tags: ['Avisos de solicitud'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El aviso con su estado actual.', content: new OA\JsonContent(required: ['aviso'], properties: [new OA\Property(property: 'aviso', ref: '#/components/schemas/AvisoDeSolicitud')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor.'),
            new OA\Response(response: 404, description: 'La cuenta no recibió un aviso de esa solicitud (`aviso_ajeno`).'),
            new OA\Response(response: 409, description: 'Ya ofertó en esta solicitud (`aviso_ya_ofertado`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function omitir(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.oferta.proveedor');

        try {
            $aviso = $this->avisos->omitir($this->usuarioId(), $id);
            $this->oleadas->revisarReserva($id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['aviso' => self::presentar($aviso)]);
    }

    /** @return array<string, int|string|null> */
    private static function presentar(AvisoDeSolicitud $aviso): array
    {
        return [
            'solicitud_id' => $aviso->solicitud_id,
            'ciclo' => $aviso->ciclo,
            'paso' => $aviso->paso,
            'avisado_en' => $aviso->avisado_en->toIso8601String(),
            'entregado_en' => $aviso->entregado_en?->toIso8601String(),
            'visto_en' => $aviso->visto_en?->toIso8601String(),
            'respondido_en' => $aviso->respondido_en?->toIso8601String(),
            'resultado' => $aviso->resultado->value,
        ];
    }
}
