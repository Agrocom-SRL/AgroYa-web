<?php

namespace App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Api;

use App\Dominios\Notificaciones\Aplicacion\PreferenciasDeAvisos;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use App\Dominios\Notificaciones\Infraestructura\Http\Requests\GuardarPreferenciasDeAvisosRequest;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

/**
 * Preferencias de aviso de la cuenta (ADR 0072): el catálogo de categorías del rol con su interruptor y un interruptor general.
 * La app pinta lo que el servidor entrega. Solo calla el push: el aviso sigue en la bandeja. El rol sale del token.
 */
#[OA\Schema(
    schema: 'PreferenciasDeAvisos',
    title: 'Preferencias de avisos por categoría',
    required: ['general', 'silencio', 'categorias'],
    properties: [
        new OA\Property(property: 'general', description: 'Interruptor general: apagado, ningún aviso suena salvo las categorías con `ignora_general`.', type: 'boolean', example: true),
        new OA\Property(property: 'silencio', description: 'Horario de silencio guardado en el servidor (ADR 0099, B): apagado por defecto. Mientras rige no suena ningún push, salvo las categorías con `ignora_general`; el aviso queda en la campana. Si `desde` es mayor que `hasta` cruza la medianoche. Aplica también a las solicitudes urgentes.', properties: [
            new OA\Property(property: 'activo', type: 'boolean', example: false),
            new OA\Property(property: 'desde', description: 'Hora de inicio HH:MM.', type: 'string', example: '22:00'),
            new OA\Property(property: 'hasta', description: 'Hora de fin HH:MM.', type: 'string', example: '06:00'),
            new OA\Property(property: 'zona', description: 'Zona horaria del horario. Solo en la respuesta.', type: 'string', example: 'America/La_Paz', readOnly: true),
        ], type: 'object'),
        new OA\Property(property: 'categorias', description: 'Las categorías del rol del token, en el orden en que se muestran. Una categoría nueva nace `activo: true`.', type: 'array', items: new OA\Items(
            required: ['id', 'titulo', 'descripcion', 'activo', 'ignora_general'],
            properties: [
                new OA\Property(property: 'id', description: 'Id estable de la categoría; es también la categoría de iOS y `data.categoria` del push.', type: 'string', example: 'mensajes'),
                new OA\Property(property: 'titulo', type: 'string', example: 'Mensajes'),
                new OA\Property(property: 'descripcion', type: 'string', example: 'Cuando la otra parte te escribe en la conversación de una solicitud.'),
                new OA\Property(property: 'activo', type: 'boolean', example: true),
                new OA\Property(property: 'ignora_general', description: 'Verdadero si el interruptor general apagado no la calla (solo su propio interruptor).', type: 'boolean', example: false),
            ],
            type: 'object',
        )),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'GuardarPreferenciasDeAvisos',
    title: 'Cambios a las preferencias de avisos',
    description: 'Parcial: lo que no se envía conserva su valor.',
    properties: [
        new OA\Property(property: 'general', type: 'boolean', example: false),
        new OA\Property(property: 'silencio', description: 'Parcial: `activo`, `desde` y `hasta` (HH:MM, distintas entre sí); lo que no se envía conserva su valor.', properties: [
            new OA\Property(property: 'activo', type: 'boolean', example: true),
            new OA\Property(property: 'desde', type: 'string', example: '22:00'),
            new OA\Property(property: 'hasta', type: 'string', example: '06:00'),
        ], type: 'object'),
        new OA\Property(property: 'categorias', description: 'Mapa `id de categoría => activo`. Un id que no es de tu rol responde 422.', type: 'object', example: ['cancelaciones' => false, 'mensajes' => true], additionalProperties: new OA\AdditionalProperties(type: 'boolean')),
    ],
    type: 'object',
)]
final class PreferenciasDeAvisosController
{
    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly PreferenciasDeAvisos $preferencias,
    ) {}

    #[OA\Get(
        path: '/api/preferencias/avisos',
        operationId: 'verPreferenciasDeAvisos',
        description: 'El catálogo de categorías de aviso del rol del token con su estado y el interruptor general. Sin nada guardado: todo activo. '
            .'Apagar algo calla solo el push; el aviso sigue en `GET /api/notificaciones`.',
        summary: 'Mis preferencias de avisos por categoría',
        security: [['tokenDispositivo' => []]],
        tags: ['Preferencias'],
        responses: [
            new OA\Response(response: 200, description: 'Las preferencias.', content: new OA\JsonContent(ref: '#/components/schemas/PreferenciasDeAvisos')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona preferencias de avisos.'),
        ],
    )]
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->preferencias->de($this->usuarioId(), $this->rol($request)));
    }

    #[OA\Put(
        path: '/api/preferencias/avisos',
        operationId: 'guardarPreferenciasDeAvisos',
        description: 'Cambia el interruptor general y/o el de categorías; lo que no se envía conserva su valor. Responde el catálogo completo ya actualizado.',
        summary: 'Guardar mis preferencias de avisos por categoría',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/GuardarPreferenciasDeAvisos')),
        tags: ['Preferencias'],
        responses: [
            new OA\Response(response: 200, description: 'Las preferencias guardadas.', content: new OA\JsonContent(ref: '#/components/schemas/PreferenciasDeAvisos')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona preferencias de avisos.'),
            new OA\Response(response: 422, description: 'Una categoría no existe para el rol del token o un valor no es booleano.'),
        ],
    )]
    public function update(GuardarPreferenciasDeAvisosRequest $request): JsonResponse
    {
        $rol = $this->rol($request);
        $categorias = array_map(boolval(...), (array) $request->input('categorias', []));
        $validas = array_map(static fn (CategoriaDeAviso $categoria): string => $categoria->value, CategoriaDeAviso::delRol($rol));

        foreach (array_keys($categorias) as $id) {
            if (! in_array((string) $id, $validas, true)) {
                throw ValidationException::withMessages(["categorias.{$id}" => __('avisos_preferencias.errores.categoria_desconocida', ['categoria' => $id])]);
            }
        }

        $general = $request->has('general') ? $request->boolean('general') : null;

        return response()->json($this->preferencias->guardar($this->usuarioId(), $rol, $general, $categorias, (array) $request->validated('silencio', [])));
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }

    /** El rol de la app con el que entró la cuenta: `operador` o `cliente` (el mismo criterio que las preferencias de negociación). */
    private function rol(Request $request): string
    {
        if ($this->identidad->tienePermiso($request, 'negociacion.oferta.proveedor')) {
            return CategoriaDeAviso::ROL_OPERADOR;
        }

        abort_unless($this->identidad->tienePermiso($request, 'negociacion.oferta.cliente'), 403, __('avisos_preferencias.errores.sin_rol'));

        return CategoriaDeAviso::ROL_CLIENTE;
    }
}
