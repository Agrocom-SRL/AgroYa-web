<?php

namespace App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api;

use App\Dominios\Calificaciones\Aplicacion\CalificarComoCliente;
use App\Dominios\Calificaciones\Aplicacion\ConsultarCalificacionesDelServicio;
use App\Dominios\Calificaciones\Aplicacion\ListarResenasDelCliente;
use App\Dominios\Calificaciones\Aplicacion\ParametrosDeCalificacion;
use App\Dominios\Calificaciones\Aplicacion\ResumirCalificacionesDelCliente;
use App\Dominios\Calificaciones\Dominio\AutorCalificacion;
use App\Dominios\Calificaciones\Dominio\EtiquetaCalificacion;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Calificaciones\Infraestructura\Http\Requests\CalificarServicioRequest;
use App\Dominios\Calificaciones\Infraestructura\Http\Resources\CalificacionResource;
use App\Dominios\Calificaciones\Infraestructura\Http\RespuestaDeCalificacion;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Calificación del servicio por el cliente (especificación §10.1, ADR 0031). Requiere
 * red: es la superficie online del cliente, sin outbox (ADR 0028). Adaptador delgado
 * (ADR 0008): el alcance (solo los servicios propios, uno ajeno es 404, invariante 5
 * de CLAUDE.md) y las reglas viven en los casos de uso.
 */
#[OA\Tag(
    name: 'Calificaciones',
    description: 'El cliente califica al proveedor y al operador de un servicio completado, durante 7 días; el proveedor califica al cliente y ve las calificaciones que recibe, y el cliente ve las reseñas que le dejan los proveedores (ADR 0031 y 0051).',
)]
#[OA\Schema(
    schema: 'ResenaDelCliente',
    title: 'Reseña que recibe el cliente',
    description: 'Una calificación que un proveedor dio al cliente (ADR 0051), con los mismos nombres de campo que `Calificacion`. '
        .'El autor es solo el nombre visible: el operador que la escribió o, si la escribió el titular, el nombre visible del proveedor; nunca su teléfono, correo ni documento. '
        .'Las ocultas por moderación no salen.',
    required: ['id', 'solicitud_id', 'autor', 'estrellas', 'etiquetas', 'comentario', 'creada_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 17),
        new OA\Property(property: 'solicitud_id', description: 'El servicio calificado, uno tuyo.', type: 'integer', example: 31),
        new OA\Property(
            property: 'autor',
            required: ['nombre'],
            properties: [new OA\Property(property: 'nombre', type: 'string', example: 'Fumigaciones del Oriente')],
            type: 'object',
        ),
        new OA\Property(property: 'estrellas', type: 'integer', minimum: 1, maximum: 5, example: 5),
        new OA\Property(property: 'etiquetas', description: 'Del catálogo del proveedor: puntualidad, comunicacion, acceso_lote, claridad_pedido. Vacía si no marcó ninguna.', type: 'array', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'comentario', type: 'string', nullable: true),
        new OA\Property(property: 'creada_en', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CalificacionesDelServicio',
    title: 'Estado de la calificación de un servicio',
    description: 'A quiénes se puede calificar en el servicio, a quiénes ya se calificó y hasta cuándo.',
    required: ['puede_calificar', 'plazo_dias', 'sujetos', 'etiquetas'],
    properties: [
        new OA\Property(property: 'puede_calificar', description: 'Verdadero si el servicio está completado, el plazo sigue abierto y falta calificar a alguien.', type: 'boolean'),
        new OA\Property(property: 'vence_en', description: 'Cuándo vence el plazo; nulo si el servicio todavía no se completó.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'plazo_dias', type: 'integer', example: 7),
        new OA\Property(
            property: 'sujetos',
            type: 'array',
            items: new OA\Items(
                required: ['tipo', 'id', 'nombre'],
                properties: [
                    new OA\Property(property: 'tipo', type: 'string', enum: ['proveedor', 'operador', 'cliente']),
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'nombre', type: 'string'),
                    new OA\Property(property: 'calificacion', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/Calificacion')]),
                ],
                type: 'object',
            ),
        ),
        new OA\Property(property: 'etiquetas', description: 'Catálogo cerrado de etiquetas que puedes usar.', type: 'array', items: new OA\Items(type: 'string')),
    ],
    type: 'object',
)]
final class CalificacionesDelClienteController
{
    private const PERMISO = 'calificaciones.calificacion.calificar_proveedor';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly CalificarComoCliente $calificar,
        private readonly ConsultarCalificacionesDelServicio $consultar,
        private readonly ParametrosDeCalificacion $parametros,
        private readonly ResumirCalificacionesDelCliente $resumen,
        private readonly ListarResenasDelCliente $resenas,
    ) {}

    #[OA\Get(
        path: '/api/solicitudes/{id}/calificaciones',
        operationId: 'verCalificacionesDelServicio',
        description: 'A quiénes puedes calificar en un servicio tuyo (el proveedor y el operador), a quiénes ya calificaste y hasta cuándo. '
            .'Solo un servicio `completada` se califica, durante 7 días desde que se completó.',
        summary: 'Estado de la calificación de un servicio',
        security: [['tokenDispositivo' => []]],
        tags: ['Calificaciones'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Estado de la calificación.', content: new OA\JsonContent(ref: '#/components/schemas/CalificacionesDelServicio')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
        ],
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $estado = $this->consultar->paraCliente($this->usuarioId(), $id);
        } catch (CalificacionInvalida $excepcion) {
            return RespuestaDeCalificacion::de($excepcion);
        }

        return response()->json(self::cuerpo($estado, AutorCalificacion::Cliente, $this->parametros->plazoDias(), $request));
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/calificaciones',
        operationId: 'calificarServicio',
        description: 'Califica al proveedor y al operador de un servicio completado: de 1 a 5 estrellas, etiquetas de un catálogo cerrado y un comentario opcional. '
            .'Cada calificación lleva su `uuid_cliente` (idempotente: reintentar el mismo devuelve la calificación ya guardada) y se guarda una sola vez por sujeto: no se edita. '
            .'Las de una misma llamada se guardan juntas o ninguna. Responde 201 si se creó alguna y 200 si todas eran reintentos.',
        summary: 'Calificar un servicio completado',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['calificaciones'],
                properties: [
                    new OA\Property(
                        property: 'calificaciones',
                        type: 'array',
                        minItems: 1,
                        maxItems: 2,
                        items: new OA\Items(
                            required: ['uuid_cliente', 'sujeto_tipo', 'estrellas'],
                            properties: [
                                new OA\Property(property: 'uuid_cliente', type: 'string', format: 'uuid'),
                                new OA\Property(property: 'sujeto_tipo', type: 'string', enum: ['proveedor', 'operador']),
                                new OA\Property(property: 'estrellas', type: 'integer', minimum: 1, maximum: 5, example: 5),
                                new OA\Property(property: 'etiquetas', type: 'array', items: new OA\Items(type: 'string', enum: ['puntualidad', 'cobertura_pareja', 'comunicacion', 'cuidado_entorno', 'orden_lote']), nullable: true),
                                new OA\Property(property: 'comentario', type: 'string', nullable: true),
                            ],
                            type: 'object',
                        ),
                    ),
                ],
                type: 'object',
            ),
        ),
        tags: ['Calificaciones'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Calificaciones guardadas.', content: new OA\JsonContent(required: ['calificaciones'], properties: [new OA\Property(property: 'calificaciones', type: 'array', items: new OA\Items(ref: '#/components/schemas/Calificacion'))], type: 'object')),
            new OA\Response(response: 200, description: 'Reintento: todas las calificaciones ya estaban guardadas.', content: new OA\JsonContent(required: ['calificaciones'], properties: [new OA\Property(property: 'calificaciones', type: 'array', items: new OA\Items(ref: '#/components/schemas/Calificacion'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
            new OA\Response(response: 409, description: 'Ya calificaste a ese sujeto en este servicio.'),
            new OA\Response(response: 422, description: 'El servicio no está completado, el plazo venció, el sujeto o las etiquetas no corresponden, o los datos son inválidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(CalificarServicioRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $resultado = $this->calificar->ejecutar($this->usuarioId(), $id, array_values((array) $request->validated('calificaciones')));
        } catch (CalificacionInvalida $excepcion) {
            return RespuestaDeCalificacion::de($excepcion);
        }

        $creada = array_filter($resultado, fn (array $r): bool => $r['creada']) !== [];

        return response()->json([
            'calificaciones' => array_map(fn (array $r): array => (new CalificacionResource($r['calificacion']))->resolve($request), $resultado),
        ], $creada ? 201 : 200);
    }

    /**
     * @param  array{puede_calificar: bool, vence_en: ?string, sujetos: list<array{tipo: string, id: int, nombre: string, calificacion: ?Calificacion}>}  $estado
     * @return array<string, mixed>
     */
    public static function cuerpo(array $estado, AutorCalificacion $autor, int $plazoDias, Request $request): array
    {
        return [
            'puede_calificar' => $estado['puede_calificar'],
            'vence_en' => $estado['vence_en'],
            'plazo_dias' => $plazoDias,
            'sujetos' => array_map(fn (array $sujeto): array => [
                'tipo' => $sujeto['tipo'],
                'id' => $sujeto['id'],
                'nombre' => $sujeto['nombre'],
                'calificacion' => $sujeto['calificacion'] === null ? null : (new CalificacionResource($sujeto['calificacion']))->resolve($request),
            ], $estado['sujetos']),
            'etiquetas' => array_map(fn (EtiquetaCalificacion $etiqueta): string => $etiqueta->value, $autor->etiquetas()),
        ];
    }

    #[OA\Get(
        path: '/api/clientes/mi/calificaciones',
        operationId: 'resumenDeCalificacionesDelCliente',
        description: 'Cómo te califican los proveedores: promedio y conteo (los de tu ficha) y cuántas calificaciones tienen cada cantidad de estrellas, sobre las mismas que entran a tu promedio (las últimas 100 que cuentan). '
            .'Trae también las reseñas (ADR 0051): cada calificación con su autor (solo el nombre visible), estrellas, etiquetas, comentario y fecha, las más recientes primero y de a 20 (`page`). Las ocultas por moderación no salen.',
        summary: 'Resumen de mis calificaciones como cliente',
        security: [['tokenDispositivo' => []]],
        tags: ['Calificaciones'],
        parameters: [new OA\Parameter(name: 'page', description: 'Página de reseñas, desde 1.', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1))],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Resumen y reseñas de las calificaciones recibidas.',
                content: new OA\JsonContent(
                    required: ['resumen', 'resenas', 'pagina', 'paginas', 'total'],
                    properties: [
                        new OA\Property(property: 'resenas', type: 'array', items: new OA\Items(ref: '#/components/schemas/ResenaDelCliente')),
                        new OA\Property(property: 'pagina', type: 'integer', example: 1),
                        new OA\Property(property: 'paginas', type: 'integer', example: 1),
                        new OA\Property(property: 'total', description: 'Cuántas reseñas visibles tienes en total.', type: 'integer', example: 6),
                        new OA\Property(
                            property: 'resumen',
                            required: ['calificacion_promedio', 'calificaciones_conteo', 'por_estrellas', 'cumplimiento', 'puntos_90d', 'nivel_reincidencia', 'restriccion'],
                            properties: [
                                new OA\Property(property: 'calificacion_promedio', type: 'string', example: '4.50'),
                                new OA\Property(property: 'calificaciones_conteo', type: 'integer', example: 6),
                                new OA\Property(property: 'rescisiones', description: 'Cuántas veces rescindiste un servicio adjudicado o en ejecución (ADR 0052), sin contar las exoneradas. Cada una suma tantas calificaciones de 1 estrella como el peso de su tramo (ADR 0058) al promedio, el conteo y el reparto.', type: 'integer', example: 0),
                                new OA\Property(property: 'cumplimiento', ref: '#/components/schemas/Cumplimiento'),
                                new OA\Property(property: 'puntos_90d', description: 'Tus puntos de reincidencia firmes en los últimos 90 días (ADR 0058).', type: 'integer', example: 0),
                                new OA\Property(property: 'nivel_reincidencia', type: 'string', enum: ['ninguno', 'aviso', 'prioridad_baja', 'suspension_propuesta', 'revision'], example: 'ninguno'),
                                new OA\Property(property: 'restriccion', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/RestriccionDeCuenta')]),
                                new OA\Property(
                                    property: 'por_estrellas',
                                    description: 'De 5 a 1 estrellas, siempre las cinco, con cuántas calificaciones tiene cada una.',
                                    type: 'array',
                                    items: new OA\Items(
                                        required: ['estrellas', 'conteo'],
                                        properties: [
                                            new OA\Property(property: 'estrellas', type: 'integer', maximum: 5, minimum: 1, example: 5),
                                            new OA\Property(property: 'conteo', type: 'integer', example: 4),
                                        ],
                                        type: 'object',
                                    ),
                                ),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'La cuenta no tiene ficha de cliente.'),
        ],
    )]
    public function resumen(Request $request): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $datos = $this->resumen->ejecutar($this->usuarioId());
            $resenas = $this->resenas->ejecutar($this->usuarioId(), max(1, (int) $request->query('page', 1)));
        } catch (CalificacionInvalida $excepcion) {
            return RespuestaDeCalificacion::de($excepcion);
        }

        $porEstrellas = [];
        foreach ($datos['por_estrellas'] as $estrellas => $conteo) {
            $porEstrellas[] = ['estrellas' => $estrellas, 'conteo' => $conteo];
        }

        return response()->json([
            'resenas' => $resenas['resenas'],
            'pagina' => $resenas['pagina'],
            'paginas' => $resenas['paginas'],
            'total' => $resenas['total'],
            'resumen' => [
                'calificacion_promedio' => $datos['calificacion_promedio'],
                'calificaciones_conteo' => $datos['calificaciones_conteo'],
                'rescisiones' => $datos['rescisiones'],
                'cumplimiento' => $datos['cumplimiento'],
                'puntos_90d' => $datos['puntos_90d'],
                'nivel_reincidencia' => $datos['nivel_reincidencia'],
                'restriccion' => $datos['restriccion'],
                'por_estrellas' => $porEstrellas,
            ],
        ]);
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }

    private function exigirPermiso(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO), 403, __('aprobacion.errores.sin_permiso'));
    }
}
