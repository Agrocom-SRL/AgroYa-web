<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Solicitudes\Aplicacion\CambiarPrecioPropuesto;
use App\Dominios\Solicitudes\Aplicacion\CancelarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\CompletarListadoDeSolicitudes;
use App\Dominios\Solicitudes\Aplicacion\CrearSolicitud;
use App\Dominios\Solicitudes\Aplicacion\EditarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\EstimarSolicitudDelCliente;
use App\Dominios\Solicitudes\Aplicacion\FinalizarTrabajo;
use App\Dominios\Solicitudes\Aplicacion\ListarSolicitudesDelCliente;
use App\Dominios\Solicitudes\Aplicacion\ObtenerSolicitudDelCliente;
use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\RepublicarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\RescindirSolicitud;
use App\Dominios\Solicitudes\Aplicacion\ResumirSolicitudesDelCliente;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CambiarPrecioRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CancelarSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CrearSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\EditarSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RescindirSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\SolicitudServicioResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Solicitudes de servicio del cliente (especificación §10.1). Requiere red: es
 * la superficie online del cliente, sin outbox (ADR 0028). Adaptador delgado
 * (ADR 0008): las reglas y el alcance (solo lo propio, un id ajeno es 404,
 * invariante 5 de CLAUDE.md) viven en los casos de uso.
 */
#[OA\Tag(
    name: 'Solicitudes',
    description: 'El cliente pide, consulta, publica y cancela servicios de fumigación (ADR 0027). Sin cobro en la app en la versión 1.',
)]
#[OA\Schema(
    schema: 'EstimacionSolicitud',
    title: 'Estimación de una solicitud',
    required: ['precio_acordado', 'hectareas'],
    properties: [
        new OA\Property(property: 'precio_ha', description: 'Precio por hectárea vigente: el acordado si ya se adjudicó; si no, el propuesto.', type: 'string', nullable: true, example: '125.0000'),
        new OA\Property(property: 'precio_acordado', description: 'Verdadero si la solicitud ya se adjudicó y el precio no cambia.', type: 'boolean'),
        new OA\Property(property: 'hectareas', type: 'string', example: '80.0000'),
        new OA\Property(property: 'monto_estimado', type: 'string', nullable: true, example: '10000.00'),
    ],
    type: 'object',
)]
final class SolicitudesController
{
    private const PERMISO = 'solicitudes.solicitud.gestionar';

    /** El permiso del rol del token de proveedor: el otro lado del servicio que puede rescindir (ADR 0052) y el que finaliza (ADR 0102). */
    private const PERMISO_PROVEEDOR = 'negociacion.oferta.proveedor';

    public function __construct(
        private readonly CrearSolicitud $crear,
        private readonly EditarSolicitud $editar,
        private readonly ListarSolicitudesDelCliente $listar,
        private readonly CompletarListadoDeSolicitudes $completar,
        private readonly ResumirSolicitudesDelCliente $resumir,
        private readonly ObtenerSolicitudDelCliente $obtener,
        private readonly EstimarSolicitudDelCliente $estimar,
        private readonly PublicarSolicitud $publicar,
        private readonly RepublicarSolicitud $republicar,
        private readonly CancelarSolicitud $cancelar,
        private readonly CambiarPrecioPropuesto $cambiarPrecio,
        private readonly RescindirSolicitud $rescindir,
        private readonly FinalizarTrabajo $finalizar,
        private readonly IdentidadOperarioToken $identidad,
    ) {}

    #[OA\Post(
        path: '/api/solicitudes',
        operationId: 'crearSolicitud',
        description: 'Crea una solicitud en `borrador`, idempotente por `uuid_cliente`: reintentar el mismo uuid responde 200 con la solicitud ya creada (nunca una segunda). '
            .'Las hectáreas no pueden superar las del terreno. `precio_ha_propuesto` (precio por hectárea que propone el cliente) puede venir acá o fijarse con `POST /api/solicitudes/{id}/precio` antes de publicar.',
        summary: 'Crear una solicitud de servicio',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['uuid_cliente', 'terreno_id', 'tipo_aplicacion', 'hectareas_solicitadas'],
                properties: [
                    new OA\Property(property: 'uuid_cliente', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'terreno_id', type: 'integer', example: 12),
                    new OA\Property(property: 'tipo_aplicacion', type: 'string', enum: ['herbicida', 'insecticida', 'fungicida', 'fertilizante_foliar', 'desecante', 'otro']),
                    new OA\Property(property: 'hectareas_solicitadas', type: 'string', example: '80'),
                    new OA\Property(property: 'cultivo', type: 'string', nullable: true),
                    new OA\Property(property: 'producto_indicado', description: 'Texto libre (marca, dosis), hasta 500 caracteres. Obligatorio si no se envían `productos`; si falta, el servidor lo arma con los nombres de los productos marcados.', type: 'string', nullable: true, example: 'Glifosato 480 SL, 2 L/ha'),
                    new OA\Property(property: 'tipo_insumo', description: 'Líquido o sólido (HU-79). Obligatorio si se envían `productos`.', type: 'string', enum: ['liquido', 'solido'], nullable: true),
                    new OA\Property(property: 'productos', description: 'Códigos de los productos marcados, sin repetir, todos del catálogo del `tipo_insumo` enviado (`GET /api/catalogos/productos`); uno fuera de ese catálogo responde 422.', type: 'array', items: new OA\Items(type: 'string', enum: ['insecticida', 'herbicida', 'fungicida', 'fertilizante', 'coadyuvante', 'antiespumante', 'semilla_pasto']), nullable: true),
                    new OA\Property(property: 'numero_aplicaciones', description: 'Cuántas aplicaciones pide, de 1 a `negociacion.aplicaciones_maximas` (3).', type: 'integer', minimum: 1, nullable: true, example: 2),
                    new OA\Property(property: 'aporta_producto', type: 'string', enum: ['cliente', 'proveedor'], nullable: true),
                    new OA\Property(property: 'ventana_desde', description: 'Fecha deseada (opcional): inicio de la ventana. Va junto con `ventana_hasta`; no vence nada y no puede estar más allá de la anticipación máxima (365 días).', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'ventana_hasta', description: 'Fecha deseada (opcional): fin de la ventana.', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'urgente', description: 'La declara el cliente; el servidor nunca la deduce de la fecha.', type: 'boolean', nullable: true),
                    new OA\Property(property: 'fecha_limite', description: 'Obligatoria si `urgente`: desde hoy hasta `negociacion.urgencia.dias_maximos` (14) días, y no anterior a la fecha deseada. Sin `urgente` se ignora y queda nula.', type: 'string', format: 'date', nullable: true, example: '2026-12-08'),
                    new OA\Property(property: 'motivo_urgencia', description: 'Opcional, del catálogo `GET /api/catalogos/urgencia`. Sin `urgente` se ignora y queda nulo.', type: 'string', enum: ['plaga', 'siembra', 'cosecha', 'clima', 'otro'], nullable: true),
                    new OA\Property(property: 'amplia_a_otros_departamentos', description: 'Abre la solicitud a operadores de otros departamentos. Por defecto false.', type: 'boolean', nullable: true),
                    new OA\Property(property: 'limpieza', description: 'Limpieza del terreno (HU-73). Si no viene, se copia la del terreno.', type: 'string', enum: ['limpio', 'algunos_obstaculos', 'muchos_obstaculos'], nullable: true),
                    new OA\Property(property: 'disposicion_lotes', description: 'Disposición de los lotes a fumigar: todo junto (`continuos`), en lotes separados pero cercanos (`separados`) o en lotes distantes entre sí (`distantes`). La declara el cliente para que el operador cotice; opcional.', type: 'string', enum: ['continuos', 'separados', 'distantes'], nullable: true),
                    new OA\Property(property: 'detalle_hectareas', description: 'Detalle libre del cliente sobre las hectáreas (máximo 500); nulo si no escribió nada.', type: 'string', maxLength: 500, nullable: true),
                    new OA\Property(property: 'observaciones', type: 'string', nullable: true),
                    new OA\Property(property: 'precio_ha_propuesto', type: 'string', nullable: true, example: '125'),
                    new OA\Property(property: 'justificacion_precio', description: 'Opcional, hasta 500 caracteres: por qué propones ese precio. Lo ve el proveedor.', type: 'string', nullable: true),
                ],
                type: 'object',
            ),
        ),
        tags: ['Solicitudes'],
        responses: [
            new OA\Response(response: 201, description: 'Solicitud creada en `borrador`.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 200, description: 'Reintento: el `uuid_cliente` ya estaba creado; devuelve esa misma solicitud.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente. Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`).'),
            new OA\Response(response: 404, description: 'El terreno no existe o es de otro cliente.'),
            new OA\Response(response: 422, description: 'Datos inválidos (también un producto fuera del catálogo de su tipo de insumo), urgente sin fecha límite o con una fecha límite pasada, más allá del tope o anterior a la fecha deseada, hectáreas mayores a las del terreno o cliente suspendido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(CrearSolicitudRequest $request): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            [$solicitud, $creada] = $this->crear->ejecutar($this->usuarioId(), $request->validated());
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        $solicitud->load(['terreno', 'historial']);

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)], $creada ? 201 : 200);
    }

    #[OA\Get(
        path: '/api/solicitudes',
        operationId: 'listarSolicitudes',
        description: 'Las solicitudes del cliente de la cuenta, de la más nueva a la más vieja. `vista=activas` deja las que siguen vivas; '
            .'`vista=historial`, las que terminaron (`calificada` o `cancelada`). `estado` filtra por un estado exacto. '
            .'`resumen` se calcula sobre TODAS las solicitudes del cliente, no sobre la página ni sobre los filtros. Cada fila trae además `oferta_adjudicada`, `puntaje_cliente` y `ofertas_vigentes`.',
        summary: 'Mis solicitudes e historial',
        security: [['tokenDispositivo' => []]],
        tags: ['Solicitudes'],
        parameters: [
            new OA\Parameter(name: 'vista', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['activas', 'historial'])),
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Página de solicitudes.',
                content: new OA\JsonContent(
                    required: ['solicitudes', 'resumen', 'pagina', 'paginas', 'total'],
                    properties: [
                        new OA\Property(property: 'solicitudes', type: 'array', items: new OA\Items(ref: '#/components/schemas/SolicitudServicio')),
                        new OA\Property(property: 'resumen', ref: '#/components/schemas/ResumenDeSolicitudes'),
                        new OA\Property(property: 'pagina', type: 'integer', example: 1),
                        new OA\Property(property: 'paginas', type: 'integer', example: 1),
                        new OA\Property(property: 'total', type: 'integer', example: 4),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'La cuenta no tiene ficha de cliente.'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $this->exigirPermiso($request);

        $vista = $request->query('vista');
        $vista = in_array($vista, [ListarSolicitudesDelCliente::VISTA_ACTIVAS, ListarSolicitudesDelCliente::VISTA_HISTORIAL], true) ? $vista : null;
        $estado = EstadoSolicitud::tryFrom((string) $request->query('estado'));

        try {
            $pagina = $this->listar->ejecutar($this->usuarioId(), $vista, $estado);
            $this->completar->ejecutar($pagina->getCollection());
            $resumen = $this->resumir->ejecutar($this->usuarioId());
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json([
            'solicitudes' => SolicitudServicioResource::collection($pagina->getCollection()),
            'resumen' => $resumen,
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->lastPage(),
            'total' => $pagina->total(),
        ]);
    }

    #[OA\Get(
        path: '/api/solicitudes/{id}',
        operationId: 'verSolicitud',
        description: 'El detalle de una solicitud propia con su terreno y el historial de cada cambio de estado.',
        summary: 'Detalle de una solicitud',
        security: [['tokenDispositivo' => []]],
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'La solicitud.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
        ],
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $solicitud = $this->obtener->ejecutar($this->usuarioId(), $id);
            $this->completar->soloCalificacion([$solicitud]);
            $this->completar->soloContactos($solicitud);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)]);
    }

    #[OA\Patch(
        path: '/api/solicitudes/{id}',
        operationId: 'editarSolicitud',
        description: 'El cliente edita su solicitud hasta antes de adjudicar (ADR 0065): en `borrador`, `abierta` y `con_ofertas`. Desde `adjudicada` responde 409 con `codigo: estado_no_permite_edicion` (ahí se rescinde y se vuelve a publicar, `POST /api/solicitudes/{id}/republicar`). '
            .'Es parcial: solo cambia lo que llega; una clave con `null` limpia un campo opcional. El servidor dice qué se puede editar en `acciones.puede_editar` y `acciones.campos_editables` de la solicitud. '
            .'**Cambio de fondo** (`terreno_id`, `hectareas_solicitadas`, `tipo_aplicacion`, `cultivo`, `numero_aplicaciones`, `tipo_insumo`): las ofertas vigentes se cierran en la misma transacción (la solicitud vuelve a `abierta` si era `con_ofertas`) y se avisa a esos operadores que puede volver a ofertar. '
            .'**Cambio menor** (los demás campos: fecha deseada, urgencia, observaciones, productos, `producto_indicado`, `aporta_producto`, `limpieza`, `amplia_a_otros_departamentos`, precio y su justificación): las ofertas siguen y se avisa solo a quienes ofertaron. '
            .'Si cambia el terreno, la ubicación congelada se recalcula como al publicar. Sin cambios reales responde 200 sin historial ni avisos. Una edición no repite el aviso de «nueva solicitud» a todos los operadores: solo lo recibe quien ahora coincide con sus filtros y antes no. '
            .'Cada edición deja un paso en el historial con `motivo` «Editada: campos…» y el mismo estado como anterior y nuevo. Una solicitud ajena responde 404.',
        summary: 'Editar una solicitud antes de adjudicar',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'terreno_id', type: 'integer', example: 12),
                new OA\Property(property: 'tipo_aplicacion', type: 'string', enum: ['herbicida', 'insecticida', 'fungicida', 'fertilizante_foliar', 'desecante', 'otro']),
                new OA\Property(property: 'hectareas_solicitadas', type: 'string', example: '60'),
                new OA\Property(property: 'cultivo', type: 'string', nullable: true, example: 'Soya'),
                new OA\Property(property: 'producto_indicado', type: 'string', nullable: true, example: 'Glifosato 480 SL, 2 L/ha'),
                new OA\Property(property: 'tipo_insumo', type: 'string', enum: ['liquido', 'solido'], nullable: true),
                new OA\Property(property: 'productos', type: 'array', nullable: true, items: new OA\Items(type: 'string', enum: ['insecticida', 'herbicida', 'fungicida', 'fertilizante', 'coadyuvante', 'antiespumante', 'semilla_pasto'])),
                new OA\Property(property: 'numero_aplicaciones', type: 'integer', nullable: true, example: 2),
                new OA\Property(property: 'aporta_producto', type: 'string', enum: ['cliente', 'proveedor']),
                new OA\Property(property: 'ventana_desde', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'ventana_hasta', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'urgente', type: 'boolean', nullable: true),
                new OA\Property(property: 'fecha_limite', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'motivo_urgencia', type: 'string', enum: ['plaga', 'siembra', 'cosecha', 'clima', 'otro'], nullable: true),
                new OA\Property(property: 'amplia_a_otros_departamentos', type: 'boolean'),
                new OA\Property(property: 'limpieza', type: 'string', enum: ['limpio', 'algunos_obstaculos', 'muchos_obstaculos'], nullable: true),
                new OA\Property(property: 'disposicion_lotes', description: 'Disposición de los lotes a fumigar: todo junto (`continuos`), en lotes separados pero cercanos (`separados`) o en lotes distantes entre sí (`distantes`). Cambio menor: no cierra las ofertas vigentes.', type: 'string', enum: ['continuos', 'separados', 'distantes'], nullable: true),
                new OA\Property(property: 'detalle_hectareas', description: 'Detalle libre del cliente sobre las hectáreas (máximo 500); nulo si no escribió nada.', type: 'string', maxLength: 500, nullable: true),
                new OA\Property(property: 'observaciones', type: 'string', nullable: true),
                new OA\Property(property: 'precio_ha_propuesto', type: 'string', example: '130'),
                new OA\Property(property: 'justificacion_precio', type: 'string', nullable: true),
            ], type: 'object'),
        ),
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(
                response: 200,
                description: 'La solicitud editada (o tal cual, si no había cambios reales), con terreno e historial.',
                content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object'),
            ),
            new OA\Response(response: 401, description: 'Sin token de dispositivo.'),
            new OA\Response(response: 403, description: 'La cuenta no puede gestionar solicitudes. Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`). Cliente con restricción vigente que edita una solicitud publicada: `cuenta_restringida`.'),
            new OA\Response(response: 404, description: 'La solicitud no existe o no es del cliente de la cuenta, o el terreno nuevo no es suyo.'),
            new OA\Response(response: 409, description: 'La solicitud ya está adjudicada o terminó: `codigo` es `estado_no_permite_edicion`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Un valor no cumple las reglas (hectáreas mayores que las del terreno, fecha deseada vencida, urgencia sin fecha límite, precio fuera de rango, productos que no son del tipo de insumo).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function update(EditarSolicitudRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $solicitud = $this->editar->ejecutar($this->usuarioId(), $id, $request->validated());
        } catch (EstadoNoPermiteAccion $excepcion) {
            return $this->conflicto($excepcion);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)]);
    }

    #[OA\Get(
        path: '/api/solicitudes/{id}/estimacion',
        operationId: 'estimarSolicitud',
        description: 'El monto estimado: hectáreas solicitadas por el precio por hectárea vigente (el propuesto, o el acordado una vez adjudicada).',
        summary: 'Monto estimado de una solicitud',
        security: [['tokenDispositivo' => []]],
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Estimación. Importes como decimal exacto en string.',
                content: new OA\JsonContent(
                    required: ['estimacion'],
                    properties: [new OA\Property(property: 'estimacion', ref: '#/components/schemas/EstimacionSolicitud')],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
        ],
    )]
    public function estimacion(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $estimacion = $this->estimar->ejecutar($this->usuarioId(), $id);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['estimacion' => $estimacion]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/publicar',
        operationId: 'publicarSolicitud',
        description: 'Abre la solicitud a los operadores: `borrador` pasa a `abierta` y queda visible en el mapa hasta que se adjudica o el cliente la cancela: la solicitud no vence sola. Exige precio por hectárea propuesto, hectáreas que no superen las del terreno, un teléfono en la cuenta, que el terreno tenga departamento y provincia coherentes entre sí y, si lleva fecha deseada, que no haya pasado; esa ubicación (más municipio) se congela en la solicitud. '
            .'Avisa a los operadores cuyas preferencias coinciden con las hectáreas.',
        summary: 'Abrir una solicitud al mercado',
        security: [['tokenDispositivo' => []]],
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Solicitud abierta.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente, o la cuenta todavía no está aprobada (`cuenta_no_aprobada`, ADR 0046: entra y arma sus borradores, pero no publica) o un administrador la puso en espera (`cuenta_en_espera`, ADR 0066; el cuerpo es `CuentaEnEspera`). Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`).', content: new OA\JsonContent(ref: '#/components/schemas/CuentaNoAprobada')),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
            new OA\Response(response: 422, description: 'Falta el precio o el teléfono, el terreno no tiene departamento o provincia (o no son coherentes), la solicitud no está en un estado que se pueda abrir o la fecha deseada ya pasó.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function publicar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $solicitud = $this->publicar->ejecutar($this->usuarioId(), $id);
        } catch (SolicitudInvalida|TransicionSolicitudNoPermitida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/republicar',
        operationId: 'republicarSolicitud',
        description: 'Vuelve a publicar una solicitud `cancelada` (cancelada por el cliente o rescindida por cualquiera de las partes) sin cargarla de nuevo (ADR 0064). La cancelada sigue como está, por auditoría y penalización: se crea una solicitud NUEVA que copia el terreno, las hectáreas, el cultivo, el tipo de aplicación, los productos, el insumo, las aplicaciones, quién aporta el producto, las observaciones, la limpieza y el precio con su justificación; la fecha deseada y la urgencia se conservan solo si siguen vigentes. No copia ofertas, adjudicación, rescisión ni historial, y la ubicación se recalcula al publicar. '
            .'Con `publicar` en `true` (por defecto) la copia se abre al mercado con las mismas reglas de `POST /api/solicitudes/{id}/publicar` y se avisa a los operadores, salvo al proveedor que rescindió la original. Si publicar falla por una regla, la copia queda en `borrador` y la respuesta es ese error; repetir la llamada la publica sin crear otra. Con `publicar` en `false` queda en `borrador`. '
            .'Es idempotente: si la cancelada ya se republicó, responde 200 con la misma solicitud nueva. El servidor dice si la acción está disponible en `acciones.puede_republicar`. Cuerpo opcional: se envía vacío, `{}` o `{"publicar": false}`.',
        summary: 'Volver a publicar una solicitud cancelada',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [new OA\Property(property: 'publicar', description: 'Si es `false`, la copia queda en `borrador`. Por defecto `true`.', type: 'boolean', default: true)], type: 'object'),
        ),
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'La cancelada ya se había republicado: la misma solicitud nueva de antes (en `borrador` se publica si se pidió).', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 201, description: 'Solicitud nueva creada, `abierta` o en `borrador` según `publicar`.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente, o se pidió publicar y la cuenta todavía no está aprobada (`cuenta_no_aprobada`) o está en espera (`cuenta_en_espera`, ADR 0066: no republica y no se crea la copia); la copia de una cuenta no aprobada o con restricción vigente (`cuenta_restringida`) queda en `borrador`. Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`).', content: new OA\JsonContent(ref: '#/components/schemas/CuentaNoAprobada')),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
            new OA\Response(response: 409, description: 'La solicitud no está cancelada (`codigo`: `estado_no_permite_republicar`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'El terreno ya no existe o, al publicar, falla una regla de publicación (precio, teléfono, hectáreas, ubicación del terreno, publicación limitada); en ese caso la copia queda en `borrador`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function republicar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);
        $datos = $request->validate(['publicar' => ['sometimes', 'boolean']]);

        try {
            [$solicitud, $creada] = $this->republicar->ejecutar($this->usuarioId(), $id, (bool) ($datos['publicar'] ?? true));
        } catch (EstadoNoPermiteAccion $excepcion) {
            return $this->conflicto($excepcion);
        } catch (SolicitudInvalida|TransicionSolicitudNoPermitida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)], $creada ? 201 : 200);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/cancelar',
        operationId: 'cancelarSolicitud',
        description: 'Cancela una solicitud propia con motivo, solo antes de adjudicar (`borrador`, `abierta` o `con_ofertas`). Es gratuita y sin penalidad. '
            .'Una solicitud adjudicada o en ejecución no se cancela por este camino: responde 409 con `codigo: usar_rescindir` y se usa `POST /api/solicitudes/{id}/rescindir` («Rescindir trabajo»), que penaliza. Una finalizada tampoco se cancela: si hay desacuerdo, se abre un reclamo.',
        summary: 'Cancelar una solicitud',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(required: ['motivo'], properties: [new OA\Property(property: 'motivo', type: 'string', example: 'Cambió la fecha de siembra')], type: 'object'),
        ),
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Solicitud cancelada.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
            new OA\Response(response: 409, description: 'La solicitud ya está adjudicada o en ejecución (`codigo`: `usar_rescindir`): se rescinde.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Falta el motivo o la solicitud ya no admite cancelación.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function cancelar(CancelarSolicitudRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $solicitud = $this->cancelar->porCliente($this->usuarioId(), $id, (string) $request->validated('motivo'));
        } catch (EstadoNoPermiteAccion $excepcion) {
            return $this->conflicto($excepcion);
        } catch (SolicitudInvalida|TransicionSolicitudNoPermitida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/precio',
        operationId: 'cambiarPrecioSolicitud',
        description: 'Cambia el precio por hectárea que propone el cliente, mientras la solicitud está en `borrador`, `abierta` o `con_ofertas`. Las ofertas vigentes no cambian; se avisa a los proveedores con una negociación vigente.',
        summary: 'Cambiar el precio propuesto',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(required: ['precio_ha_propuesto'], properties: [new OA\Property(property: 'precio_ha_propuesto', type: 'string', example: '130'), new OA\Property(property: 'justificacion_precio', description: 'Opcional, hasta 500 caracteres. Si se envía (incluso nulo) reemplaza la anterior; si se omite, se conserva.', type: 'string', nullable: true)], type: 'object'),
        ),
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Solicitud con el precio nuevo.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente. Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`). Cliente sancionado: `cuenta_no_aprobada` (suspendida o de baja) o `cuenta_restringida`.'),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
            new OA\Response(response: 422, description: 'Precio inválido o la solicitud ya no admite el cambio.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function precio(CambiarPrecioRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $solicitud = $this->cambiarPrecio->ejecutar($this->usuarioId(), $id, (string) $request->validated('precio_ha_propuesto'), $request->validated('justificacion_precio'), $request->has('justificacion_precio'));
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/rescindir',
        operationId: 'rescindirSolicitud',
        description: 'Rescinde un trabajo ya adjudicado o en ejecución (ADR 0052 y 0058). Lo puede pedir el cliente de la solicitud o el proveedor adjudicado (titular o operador de su equipo), con motivo obligatorio y una `causa` (`propia` por defecto, `fuerza_mayor` o `incumplimiento_contraparte`). En una sola operación la solicitud pasa a `cancelada` con `rescindida_por`, `motivo_rescision`, `rescindida_en`, `rescision_causa` y `rescision_tramo`, y quien rescinde recibe una penalización registrada aparte (nunca escribe en las calificaciones de la otra parte). El servidor calcula el tramo: `gracia` (hasta 2 h desde la adjudicación: sin estrellas ni puntos), `anticipada` (faltan más de 72 h para `inicio_desde`: 1 estrella de 1 y 1 punto), `cercana` (72 h o menos, o rango abierto sin «Trabajo iniciado»: 2 y 2) o `iniciada` (marcado «Trabajo iniciado»: 3 y 3). Con `fuerza_mayor` o `incumplimiento_contraparte` la penalización es provisional: cuenta en el promedio pero no en los puntos hasta que un administrador la exonere o la confirme (72 h para subir evidencia en `POST /api/penalizaciones/{id}/evidencias`). `GET /api/solicitudes/{id}/rescision/consecuencia` muestra antes la consecuencia exacta; si se envía su `version_consecuencia` y ya no coincide, responde 409 `consecuencia_cambio` con la consecuencia nueva. La contraparte puede calificar a quien rescindió durante el mismo plazo que tras finalizar, contado desde `rescindida_en`. '
            .'Antes de adjudicar se sigue usando `cancelar` (cliente) y `retirar` la oferta (proveedor). Para terminar sin penalización, `POST /api/solicitudes/{id}/rescision-mutua`.',
        summary: 'Rescindir un servicio adjudicado o en ejecución',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(required: ['motivo'], properties: [
                new OA\Property(property: 'motivo', description: 'Obligatorio, de 10 a 500 caracteres una vez recortado.', type: 'string', minLength: 10, maxLength: 500, example: 'El dron quedó en reparación y no llegamos a la fecha acordada.'),
                new OA\Property(property: 'causa', description: 'Por defecto `propia` (firme). `fuerza_mayor` e `incumplimiento_contraparte` quedan provisionales hasta que un administrador decida.', type: 'string', enum: ['propia', 'fuerza_mayor', 'incumplimiento_contraparte'], default: 'propia'),
                new OA\Property(property: 'version_consecuencia', description: 'La `version_consecuencia` de la vista previa de esa misma causa. Opcional.', type: 'string', nullable: true, example: 'a1b2c3d4e5f60718'),
            ], type: 'object'),
        ),
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Servicio rescindido: la solicitud queda `cancelada` con los campos de rescisión.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del servicio: no se confirma que existe (invariante 5).'),
            new OA\Response(response: 409, description: 'La solicitud ya no está `adjudicada` ni `en_ejecucion` (`codigo`: `estado_no_permite_rescindir`), o cambió la consecuencia entre la vista previa y la confirmación (`codigo`: `consecuencia_cambio`, con la `consecuencia` vigente).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Falta el motivo, no tiene entre 10 y 500 caracteres o la causa no es válida.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function rescindir(RescindirSolicitudRequest $request, int $id): JsonResponse
    {
        $this->exigirPermisoDeParte($request);

        try {
            $solicitud = $this->rescindir->ejecutar($this->usuarioId(), $id, (string) $request->validated('motivo'), (string) ($request->validated('causa') ?? 'propia'), $request->validated('version_consecuencia'));
        } catch (EstadoNoPermiteAccion $excepcion) {
            return $this->conflicto($excepcion);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)]);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/finalizar',
        operationId: 'finalizarSolicitud',
        description: 'El operador marca «Trabajo terminado» (ADR 0102). Lo pide el proveedor adjudicado (titular u operador), con la misma regla de partes que `POST /api/solicitudes/{id}/rescindir`. Pasa de `adjudicada` o `en_ejecucion` a `finalizada`, sin exigir que se haya marcado «Trabajo iniciado». `monto_final` es las hectáreas solicitadas por el precio acordado, en decimal exacto; `hectareas_ejecutadas` queda igual a las solicitadas y `porcentaje_avance` en `100.00`. Abre el plazo de calificación (`finalizada_en`) y avisa a la contraparte de quien finalizó. Sin cuerpo: se envía vacío o `{}`. '
            .'**Obsoleto:** el cliente de la solicitud todavía puede pedirlo, solo por compatibilidad con las apps 1.0.2 ya instaladas; una app nueva de cliente no debe usarlo y se retirará según el criterio del ADR 0102.',
        summary: 'Marcar «Trabajo terminado» (operador)',
        security: [['tokenDispositivo' => []]],
        tags: ['Solicitudes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Servicio finalizado, con `monto_final` congelado.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor ni de cliente.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo: no se confirma que existe (invariante 5).'),
            new OA\Response(response: 409, description: 'La solicitud ya no está `adjudicada` ni `en_ejecucion` (`codigo`: `estado_no_permite_finalizar`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function finalizar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermisoDeParte($request);

        try {
            $solicitud = $this->finalizar->ejecutar($this->usuarioId(), $id);
        } catch (EstadoNoPermiteAccion $excepcion) {
            return $this->conflicto($excepcion);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)]);
    }

    private function conflicto(EstadoNoPermiteAccion $excepcion): JsonResponse
    {
        return response()->json([
            'message' => $excepcion->getMessage(),
            'codigo' => $excepcion->codigo,
            ...($excepcion->detalle === null ? [] : ['consecuencia' => $excepcion->detalle]),
        ], 409);
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }

    /** Cualquiera de las dos partes del trabajo: el cliente o el proveedor (titular u operador). */
    private function exigirPermisoDeParte(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO) || $this->identidad->tienePermiso($request, self::PERMISO_PROVEEDOR), 403, __('aprobacion.errores.sin_permiso'));
    }

    private function exigirPermiso(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO), 403, __('aprobacion.errores.sin_permiso'));
    }
}
