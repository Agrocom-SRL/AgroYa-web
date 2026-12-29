<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Solicitudes\Aplicacion\ListarServiciosDelProveedor;
use App\Dominios\Solicitudes\Aplicacion\VerServicioDelProveedor;
use App\Dominios\Solicitudes\Contratos\ServicioDelProveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Los servicios del proveedor para la app del operador (ADR 0052). Adaptador delgado (ADR 0008): el
 * alcance (solo lo suyo) vive en el caso de uso.
 */
#[OA\Schema(
    schema: 'TerrenoDeServicio',
    title: 'Terreno de un servicio',
    description: 'El terreno sobre el que se presta el servicio. Hectáreas como decimal exacto en string (invariante 6).',
    required: ['nombre', 'hectareas', 'acceso_dificil'],
    properties: [
        new OA\Property(property: 'nombre', type: 'string', example: 'Lote Norte'),
        new OA\Property(property: 'hectareas', type: 'string', example: '120.5000'),
        new OA\Property(property: 'geometria', description: 'GeoJSON, o null si no está cargado.', type: 'object', nullable: true),
        new OA\Property(property: 'referencias_acceso', type: 'string', nullable: true),
        new OA\Property(property: 'colindantes_sensibles', description: 'Apiarios, cultivos orgánicos, viviendas.', type: 'string', nullable: true),
        new OA\Property(property: 'acceso_dificil', type: 'boolean', example: false),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ServicioDelProveedor',
    title: 'Servicio del proveedor',
    description: 'Una solicitud adjudicada al proveedor o a su equipo (ADR 0052). El contacto del cliente viaja porque el servicio ya está adjudicado a esta cuenta. '
        .'`rescindida_por`, `motivo_rescision` y `rescindida_en` solo vienen en un servicio `cancelada` por rescisión; `monto_final` solo en uno `finalizada`, `calificada` o `en_reclamo`. '
        .'`hectareas_ejecutadas` y `porcentaje_avance` quedan como las dejó el cierre del trabajo (hectáreas solicitadas y 100).',
    required: ['id', 'uuid_cliente', 'estado', 'equipo_id', 'tipo_aplicacion', 'hectareas_solicitadas', 'producto_indicado', 'aporta_producto', 'urgente', 'terreno', 'puede_calificar_cliente', 'calificacion', 'updated_at'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 31),
        new OA\Property(property: 'uuid_cliente', type: 'string', example: '9a1b7e3e-2f7a-4b3d-8c1e-6f2a1d9c4b0a'),
        new OA\Property(property: 'estado', type: 'string', enum: ['adjudicada', 'en_ejecucion', 'finalizada', 'calificada', 'en_reclamo', 'cancelada'], example: 'adjudicada'),
        new OA\Property(property: 'equipo_id', type: 'integer', example: 7),
        new OA\Property(property: 'tipo_aplicacion', type: 'string', enum: ['herbicida', 'insecticida', 'fungicida', 'fertilizante_foliar', 'desecante', 'otro']),
        new OA\Property(property: 'hectareas_solicitadas', type: 'string', example: '80.0000'),
        new OA\Property(property: 'cultivo', type: 'string', nullable: true, example: 'Soya'),
        new OA\Property(property: 'producto_indicado', type: 'string', example: 'Glifosato 480 SL, 2 L/ha'),
        new OA\Property(property: 'aporta_producto', type: 'string', enum: ['cliente', 'proveedor']),
        new OA\Property(property: 'ventana_desde', type: 'string', format: 'date', nullable: true, example: '2026-12-01'),
        new OA\Property(property: 'ventana_hasta', type: 'string', format: 'date', nullable: true, example: '2026-12-10'),
        new OA\Property(property: 'urgente', type: 'boolean', example: false),
        new OA\Property(property: 'limpieza', description: 'Obstáculos del terreno que declaró el cliente (los nombres están en `GET /api/catalogos/productos`). Nulo si no lo declaró.', type: 'string', enum: ['limpio', 'algunos_obstaculos', 'muchos_obstaculos'], nullable: true, example: 'algunos_obstaculos'),
        new OA\Property(property: 'disposicion_lotes', description: 'Disposición de los lotes a fumigar: todo junto (`continuos`), separados pero cercanos (`separados`) o distantes entre sí (`distantes`). Nulo si el cliente no la declaró.', type: 'string', enum: ['continuos', 'separados', 'distantes'], nullable: true, example: 'continuos'),
        new OA\Property(property: 'detalle_hectareas', description: 'Detalle libre del cliente sobre las hectáreas (máximo 500); nulo si no escribió nada.', type: 'string', maxLength: 500, nullable: true),
        new OA\Property(property: 'observaciones', type: 'string', nullable: true),
        new OA\Property(property: 'terreno', ref: '#/components/schemas/TerrenoDeServicio'),
        new OA\Property(property: 'precio_ha_propuesto', description: 'Lo que propuso el cliente al abrir la solicitud.', type: 'string', nullable: true, example: '125.0000'),
        new OA\Property(property: 'precio_ha_acordado', description: 'El precio de la oferta adjudicada.', type: 'string', nullable: true, example: '118.0000'),
        new OA\Property(property: 'hectareas_ejecutadas', type: 'string', nullable: true, example: '80.0000'),
        new OA\Property(property: 'porcentaje_avance', type: 'string', example: '100.00'),
        new OA\Property(property: 'contacto', description: 'El cliente y su teléfono.', properties: [new OA\Property(property: 'nombre', type: 'string'), new OA\Property(property: 'telefono', type: 'string', nullable: true)], type: 'object', nullable: true),
        new OA\Property(property: 'contactos_de_referencia', description: 'Los contactos de referencia del cliente (ADR 0109); lista vacía si no registró ninguno. Vacía pasados 30 días (configurable) desde que el trabajo terminó o se rescindió; con un reclamo, desde que se resuelve.', type: 'array', items: new OA\Items(ref: '#/components/schemas/ContactoDeLaOtraParte')),
        new OA\Property(property: 'rescindida_por', type: 'string', enum: ['cliente', 'proveedor', 'mutuo'], nullable: true),
        new OA\Property(property: 'motivo_rescision', description: 'Motivo que escribió quien rescindió. Nulo si no se rescindió o si el proveedor es la contraparte de quien rescindió: solo lo ve quien rescindió (o las dos partes, si fue de mutuo acuerdo) y el panel (decisión del 21/12/2026).', type: 'string', nullable: true),
        new OA\Property(property: 'rescindida_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'monto_final', description: 'Hectáreas ejecutadas por el precio acordado, congelado al finalizar; es lo que el cliente paga fuera de la app.', type: 'string', nullable: true, example: '9440.00'),
        new OA\Property(property: 'puede_calificar_cliente', description: 'Obsoleto, usa `calificacion.puede_calificar`. Verdadero si tu proveedor aún no calificó al cliente de este servicio y el plazo de 7 días desde `finalizada_en` o `rescindida_en` sigue abierto. Siempre falso en un servicio activo o en reclamo: la app no replica la regla del plazo.', type: 'boolean', example: false),
        new OA\Property(property: 'calificacion', description: 'Vigente: si el proveedor aún puede calificar al cliente, hasta cuándo y si ya lo hizo; con los mismos nombres que `calificacion` en las solicitudes del cliente. `puede_calificar_cliente` se conserva por compatibilidad con la app publicada y siempre vale lo mismo que `calificacion.puede_calificar`.', ref: '#/components/schemas/CalificacionDeLaSolicitud'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', example: '2026-12-01T12:00:00+00:00'),
        new OA\Property(property: 'inicio_desde', description: 'Rango de inicio acordado, congelado al adjudicar (ADR 0058): primer día en que puede empezar el trabajo. Nulo si la solicitud no tenía fecha deseada. Solo cambia por una reprogramación aceptada.', type: 'string', format: 'date', nullable: true, example: '2026-12-01'),
        new OA\Property(property: 'inicio_hasta', description: 'Último día del rango de inicio acordado.', type: 'string', format: 'date', nullable: true, example: '2026-12-10'),
        new OA\Property(property: 'iniciada_en', description: 'Cuándo una de las partes marcó «Trabajo iniciado» (`POST /api/solicitudes/{id}/iniciado`). El sistema nunca lo marca solo.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'iniciada_por', description: 'Quién marcó «Trabajo iniciado».', type: 'string', enum: ['cliente', 'proveedor'], nullable: true),
        new OA\Property(property: 'rescision_causa', description: 'Causa con que se rescindió (ADR 0058). Nula si no se rescindió.', type: 'string', enum: ['propia', 'fuerza_mayor', 'incumplimiento_contraparte', 'mutuo_acuerdo'], nullable: true),
        new OA\Property(property: 'rescision_tramo', description: 'Tramo que calculó el servidor al rescindir (decide el peso y los puntos). Nulo si no se rescindió o fue de mutuo acuerdo.', type: 'string', enum: ['gracia', 'anticipada', 'cercana', 'iniciada', 'sin_tramo'], nullable: true),
        new OA\Property(property: 'reprogramacion_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/ReprogramacionPendiente')]),
        new OA\Property(property: 'rescision_mutua_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/RescisionMutuaPendiente')]),
    ],
    type: 'object',
)]
final class ServiciosDelProveedorController
{
    /** Lo que identifica el lado proveedor del token: lo tienen el titular y el operador de su equipo. */
    private const string PERMISO = 'negociacion.oferta.proveedor';

    public function __construct(
        private readonly ListarServiciosDelProveedor $listar,
        private readonly VerServicioDelProveedor $ver,
        private readonly IdentidadOperarioToken $identidad,
    ) {}

    #[OA\Get(
        path: '/api/proveedores/mi/servicios',
        operationId: 'listarMisServicios',
        description: 'Los servicios que lleva la cuenta: los adjudicados a su proveedor (si es titular) o a un equipo en el que es operador, en estado `adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `en_reclamo` o `cancelada` por rescisión (`rescindida_por` no nulo); así el operador sigue viendo el servicio cuando el cliente ya lo calificó y puede calificar al cliente (`puede_calificar_cliente`). '
            .'Los activos (`adjudicada`, `en_ejecucion`) van primero y, dentro de cada grupo, el más reciente primero. Sin paginación: el volumen de un proveedor es de decenas de servicios. '
            .'Incluye el contacto del cliente porque cada servicio ya está adjudicado a esta cuenta; nunca trae servicios de otros proveedores. Una cuenta sin proveedor ni equipo recibe la lista vacía.',
        summary: 'Mis servicios (proveedor y operador)',
        security: [['tokenDispositivo' => []]],
        tags: ['Solicitudes'],
        responses: [
            new OA\Response(response: 200, description: 'Los servicios de la cuenta.', content: new OA\JsonContent(required: ['servicios'], properties: [new OA\Property(property: 'servicios', type: 'array', items: new OA\Items(ref: '#/components/schemas/ServicioDelProveedor'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor ni de operador.'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO), 403, __('aprobacion.errores.sin_permiso'));

        return response()->json([
            'servicios' => array_map(
                static fn (ServicioDelProveedor $servicio): array => $servicio->toArray(),
                $this->listar->ejecutar((int) Auth::guard('sanctum')->id()),
            ),
        ]);
    }

    #[OA\Get(
        path: '/api/proveedores/mi/servicios/{id}',
        operationId: 'verMiServicio',
        description: 'Un servicio de la cuenta por id de solicitud, con la misma forma de cada elemento de `GET /api/proveedores/mi/servicios`. Responde mientras el servicio sea visible para la cuenta: tras adjudicar, finalizar, calificar y rescindir (`adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `en_reclamo` o `cancelada` por rescisión). '
            .'El alcance sale del token: el servicio de otro proveedor o equipo, una solicitud que no es un servicio visible y un id inexistente responden igual, 404.',
        summary: 'Ver un servicio mío (proveedor y operador)',
        security: [['tokenDispositivo' => []]],
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', description: 'Id de la solicitud.', in: 'path', required: true, schema: new OA\Schema(type: 'integer', example: 31))],
        responses: [
            new OA\Response(response: 200, description: 'El servicio.', content: new OA\JsonContent(required: ['servicio'], properties: [new OA\Property(property: 'servicio', ref: '#/components/schemas/ServicioDelProveedor')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor ni de operador.'),
            new OA\Response(response: 404, description: 'No existe o no es un servicio de esta cuenta.'),
        ],
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO), 403, __('aprobacion.errores.sin_permiso'));

        $servicio = $this->ver->ejecutar((int) Auth::guard('sanctum')->id(), $id);

        abort_if($servicio === null, 404);

        return response()->json(['servicio' => $servicio->toArray()]);
    }
}
