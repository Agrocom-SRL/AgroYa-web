<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Aplicacion\PaginaPorCursor;
use App\Dominios\Flota\Contratos\DronNoElegible;
use App\Dominios\Negociacion\Aplicacion\ConsultarOfertas;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Aplicacion\Presentacion;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\CompararOfertasRequest;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\ContraofertarRequest;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\OfertarRequest;
use App\Dominios\Negociacion\Infraestructura\Http\RespuestaDeNegociacion;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Ofertas y contraofertas (`negociacion-contrato.md` §2 y §3). Requieren red: la
 * negociación es una conversación entre dos personas y no pasa por el outbox. Adaptador
 * delgado (ADR 0008): el lado (cliente o proveedor) lo decide el rol del token; el
 * alcance y las reglas viven en los casos de uso. Una oferta ajena responde 404.
 */
#[OA\Tag(name: 'Ofertas', description: 'El proveedor ofrece su precio por hectárea, cada parte contraoferta a la otra y el cliente elige: aceptar una oferta adjudica la solicitud.')]
#[OA\Schema(
    schema: 'Oferta',
    title: 'Oferta o contraoferta',
    description: 'El precio por hectárea que una parte pone sobre una solicitud. El autor alterna: número impar es del proveedor, par es del cliente. El cliente la recibe además con `proveedor` (calificación, tasa de cancelación, dron y fotos aprobadas) y, en el comparador, con `historial`.',
    required: ['id', 'uuid_cliente', 'solicitud_id', 'numero', 'autor', 'tipo', 'precio_ha', 'monto_estimado', 'estado', 'es_definitiva', 'vence_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 41),
        new OA\Property(property: 'uuid_cliente', type: 'string', format: 'uuid'),
        new OA\Property(property: 'solicitud_id', type: 'integer', example: 31),
        new OA\Property(property: 'proveedor_id', type: 'integer', example: 3),
        new OA\Property(property: 'equipo_id', type: 'integer', nullable: true),
        new OA\Property(property: 'numero', description: 'Posición en la negociación: 1 es la primera oferta del proveedor.', type: 'integer', example: 1),
        new OA\Property(property: 'autor', type: 'string', enum: ['proveedor', 'cliente']),
        new OA\Property(property: 'tipo', type: 'string', enum: ['acepta_propuesta', 'contraoferta']),
        new OA\Property(property: 'precio_ha', type: 'string', example: '118.0000'),
        new OA\Property(property: 'monto_estimado', description: 'Total estimado: hectáreas solicitadas por `precio_ha`. Lo calcula el servidor (decimal exacto) y es de solo lectura; si una app lo envía, se ignora.', type: 'string', example: '9440.00'),
        new OA\Property(property: 'estado', type: 'string', enum: ['vigente', 'aceptada', 'reemplazada', 'rechazada', 'retirada', 'vencida', 'cerrada']),
        new OA\Property(property: 'es_definitiva', description: 'La última de la negociación: solo se acepta o se rechaza.', type: 'boolean'),
        new OA\Property(property: 'no_disponible', description: '`true` si la oferta se retiró sola porque el operador ya no está disponible (su `estado` es `retirada`). El operador puede volver a ofertar más adelante (ADR 0118).', type: 'boolean'),
        new OA\Property(property: 'nota', type: 'string', nullable: true),
        new OA\Property(property: 'justificacion_precio', description: 'Texto opcional (hasta 500 caracteres, sin HTML) con que el autor de esta oferta explica su precio; lo ve la contraparte. Lo escribe solo el autor y no se edita: una contraoferta es otra fila.', type: 'string', nullable: true, example: 'Incluye el traslado del dron y dos pasadas.'),
        new OA\Property(property: 'oferta_anterior_id', type: 'integer', nullable: true),
        new OA\Property(property: 'vence_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'respondida_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'creada_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'departamento_codigo', description: 'Solo para el proveedor: código INE del departamento de la solicitud (`GET /api/catalogos/ubicaciones`).', type: 'string', nullable: true, example: '07'),
        new OA\Property(property: 'lote', description: 'Solo para el proveedor: nombre del lote del cliente. Viene solo cuando la solicitud quedó adjudicada a ese proveedor; antes es `null`.', type: 'string', nullable: true, example: 'Lote Norte'),
        new OA\Property(property: 'proveedor', description: 'Solo para el cliente: `nombre`, `tipo` (`propio`, `independiente` o `tercero`), `foto_url` (foto de perfil del operador del equipo o del titular, URL firmada de corta vida que se pide sin token; `null` si no hay), calificación, `cumplimiento` (trabajos terminados sobre los últimos 20, desde 5 trabajos; reemplaza la tasa de cancelación, que sigue llegando como `tasa_cancelacion` pero está obsoleta) y dron con fotos aprobadas.', type: 'object', nullable: true),
        new OA\Property(property: 'historial', description: 'Solo en el comparador del cliente: las ofertas de esa negociación.', type: 'array', items: new OA\Items(type: 'object'), nullable: true),
    ],
    type: 'object',
)]
final class OfertasController
{
    use ActuaDeLaCuenta;

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly Negociar $negociar,
        private readonly ConsultarOfertas $consultar,
    ) {}

    #[OA\Post(
        path: '/api/solicitudes/{id}/ofertas',
        operationId: 'ofertarSolicitud',
        description: 'La primera oferta del proveedor sobre una solicitud `abierta` o `con_ofertas`. `tipo=acepta_propuesta` acepta exactamente el precio propuesto; `tipo=contraoferta` indica `precio_ha`, distinto del propuesto. Sin `equipo_id` usa el primer equipo apto. Idempotente por `uuid_cliente`: reintentar responde 200 con la misma oferta. '
            .'Solo cuentas de proveedor aprobadas y con un equipo apto; un proveedor no oferta sobre solicitudes de su propia cuenta de cliente ni de otra cuenta de la misma persona.',
        summary: 'Ofertar sobre una solicitud',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['uuid_cliente', 'tipo'],
                properties: [
                    new OA\Property(property: 'uuid_cliente', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'tipo', type: 'string', enum: ['acepta_propuesta', 'contraoferta']),
                    new OA\Property(property: 'precio_ha', description: 'Obligatorio en `contraoferta`.', type: 'string', nullable: true, example: '118'),
                    new OA\Property(property: 'equipo_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'dron_id', description: 'Opcional: un dron propio y aprobado. Pasa a ser el principal en la misma transacción; las ofertas anteriores conservan el suyo. Sin él se usa el principal (ADR 0118).', type: 'integer', nullable: true),
                    new OA\Property(property: 'nota', type: 'string', nullable: true, example: 'Puedo ir la primera semana.'),
                    new OA\Property(property: 'justificacion_precio', description: 'Opcional, hasta 500 caracteres: por qué ofreces ese precio. Lo ve el cliente.', type: 'string', nullable: true, example: 'Incluye el traslado del dron.'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Ofertas'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Oferta creada.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 200, description: 'Reintento: ya existía una oferta con ese `uuid_cliente`.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`proveedor_no_habilitado` también si otra cuenta del mismo equipo está sancionada (ADR 0058). El rol no oferta, el proveedor no tiene un equipo apto (`proveedor_no_habilitado`) o la cuenta todavía no está aprobada (`cuenta_no_aprobada`, ADR 0046: entra y ve sus pantallas, pero no oferta) o un administrador la puso en espera (`cuenta_en_espera`, ADR 0066: no oferta sobre solicitudes nuevas; el cuerpo es `CuentaEnEspera`). Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 404, description: 'La solicitud no existe, la cuenta no es de un proveedor o el `dron_id` no es suyo.'),
            new OA\Response(response: 409, description: 'La solicitud ya no está abierta, o ya hay una negociación vigente o cerrada con este proveedor. `otra_parte_no_disponible`: ya negoció con un cliente que hoy no está disponible. `operador_con_trabajo`: tiene un trabajo en marcha y este no termina más de 3 días antes de que empiece, o falta una fecha (ADR 0118). `dron_no_aprobado`, `dron_en_otro_equipo` u `operador_no_disponible`: el `dron_id` no se puede usar.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Precio inválido, sin equipo apto o sobre su propia cuenta.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(OfertarRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.oferta.proveedor');

        try {
            [$oferta, $creada] = $this->negociar->ofertar($this->usuarioId(), $id, $request->validated());
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        } catch (DronNoElegible $excepcion) {
            return response()->json(array_filter(['message' => $excepcion->getMessage(), 'codigo' => $excepcion->codigo]), $excepcion->estatus);
        }

        return response()->json(['oferta' => Presentacion::oferta($oferta)], $creada ? 201 : 200);
    }

    #[OA\Get(
        path: '/api/solicitudes/{id}/ofertas',
        operationId: 'compararOfertas',
        description: 'El comparador del cliente: una fila por proveedor con su oferta más reciente, el historial de esa negociación y los datos del proveedor para decidir (tipo, calificación, cumplimiento, modelo del dron y fotos aprobadas), con el total estimado y la justificación del precio de cada oferta. Las vigentes van primero. `orden` (por defecto `recomendado`: proveedores propios de Agrocom primero, luego mayor calificación, luego menor precio, luego la más antigua; dentro de cada grupo, los de cumplimiento bajo van al final, ADR 0058) y los filtros opcionales solo ordenan o reducen la lista, nunca agregan datos de contacto (que llegan tras adjudicar). La disponibilidad del proveedor no es un filtro del cliente. Solo el cliente de la solicitud; la de otro cliente responde 404.',
        summary: 'Comparar las ofertas recibidas',
        security: [['tokenDispositivo' => []]],
        tags: ['Ofertas'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'orden', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['recomendado', 'precio', 'calificacion', 'reciente'], default: 'recomendado')),
            new OA\Parameter(name: 'precio_ha_min', in: 'query', required: false, description: 'Precio por hectárea mínimo (decimal, hasta 4 decimales).', schema: new OA\Schema(type: 'string', example: '100')),
            new OA\Parameter(name: 'precio_ha_max', in: 'query', required: false, description: 'Precio por hectárea máximo (decimal, hasta 4 decimales; no menor que el mínimo).', schema: new OA\Schema(type: 'string', example: '130')),
            new OA\Parameter(name: 'monto_max', in: 'query', required: false, description: 'Total estimado máximo (decimal, hasta 2 decimales).', schema: new OA\Schema(type: 'string', example: '10000')),
            new OA\Parameter(name: 'calificacion_min', in: 'query', required: false, description: 'Calificación promedio mínima del proveedor (0 a 5).', schema: new OA\Schema(type: 'string', example: '4.5')),
            new OA\Parameter(name: 'tipo_proveedor', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['propio', 'independiente', 'tercero'])),
            new OA\Parameter(name: 'capacidad_tanque_min', in: 'query', required: false, description: 'Capacidad mínima del tanque del dron de la oferta, en litros; deja fuera las ofertas sin dron.', schema: new OA\Schema(type: 'string', example: '30')),
            new OA\Parameter(name: 'cursor', in: 'query', required: false, description: 'Cursor opaco (`siguiente_cursor` de la respuesta anterior). Con `cursor` o `limite` la lista se pagina; sin ninguno responde completa, como antes.', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'limite', in: 'query', required: false, description: 'Filas por página: 20 por defecto, máximo 50.', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 20)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Ofertas.', content: new OA\JsonContent(required: ['ofertas'], properties: [new OA\Property(property: 'ofertas', type: 'array', items: new OA\Items(ref: '#/components/schemas/Oferta')), new OA\Property(property: 'siguiente_cursor', description: 'Solo cuando la petición trae `cursor` o `limite`: cursor de la página siguiente o nulo si ya no hay más.', type: 'string', nullable: true)], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente.'),
            new OA\Response(response: 404, description: 'No existe o es de otro cliente.'),
            new OA\Response(response: 422, description: 'Orden o filtro inválido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function deLaSolicitud(CompararOfertasRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.oferta.cliente');

        try {
            $ofertas = $this->consultar->delCliente($this->usuarioId(), $id, $request->validated());

            return $this->responder($request, $ofertas);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }
    }

    #[OA\Get(
        path: '/api/ofertas',
        operationId: 'listarOfertas',
        description: 'Las ofertas de la cuenta, de la más nueva a la más vieja. Para el proveedor: las de su proveedor (sin precios de otros proveedores). Para el cliente: con `solicitud_id`, las de esa solicitud propia.',
        summary: 'Mis ofertas',
        security: [['tokenDispositivo' => []]],
        tags: ['Ofertas'],
        parameters: [
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['vigente', 'aceptada', 'reemplazada', 'rechazada', 'retirada', 'vencida', 'cerrada'])),
            new OA\Parameter(name: 'solicitud_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'cursor', in: 'query', required: false, description: 'Cursor opaco (`siguiente_cursor` de la respuesta anterior). Con `cursor` o `limite` la lista se pagina; sin ninguno responde completa, como antes.', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'limite', in: 'query', required: false, description: 'Filas por página: 20 por defecto, máximo 50.', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 20)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Ofertas.', content: new OA\JsonContent(required: ['ofertas'], properties: [new OA\Property(property: 'ofertas', type: 'array', items: new OA\Items(ref: '#/components/schemas/Oferta')), new OA\Property(property: 'siguiente_cursor', description: 'Solo cuando la petición trae `cursor` o `limite`: cursor de la página siguiente o nulo si ya no hay más.', type: 'string', nullable: true)], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no negocia.'),
            new OA\Response(response: 404, description: 'La cuenta no pertenece a ningún proveedor o la solicitud no es suya.'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $lado = $this->lado($request);
        $solicitudId = $request->query('solicitud_id') === null ? null : (int) $request->query('solicitud_id');
        $estado = is_string($request->query('estado')) ? $request->query('estado') : null;
        $paginada = PaginaPorCursor::pedida($request->query());

        try {
            if ($lado === Negociar::LADO_PROVEEDOR) {
                if ($paginada) {
                    $datos = $request->validate(PaginaPorCursor::reglas());
                    $pagina = $this->consultar->delProveedorPaginado($this->usuarioId(), $estado, $solicitudId, PaginaPorCursor::limite($datos), $datos['cursor'] ?? null);

                    return response()->json(['ofertas' => $pagina['ofertas'], 'siguiente_cursor' => $pagina['siguiente_cursor']]);
                }

                return response()->json(['ofertas' => $this->consultar->delProveedor($this->usuarioId(), $estado, $solicitudId)]);
            }

            $ofertas = $this->consultar->delCliente($this->usuarioId(), $solicitudId ?? 0, $request->validate(CompararOfertasRequest::reglas()));
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return $this->responder($request, $ofertas);
    }

    /**
     * La lista del cliente (el comparador), completa como siempre o, si la petición trae `cursor` o
     * `limite`, paginada por cursor sobre el orden ya calculado.
     *
     * @param  list<array<string, mixed>>  $ofertas
     */
    private function responder(Request $request, array $ofertas): JsonResponse
    {
        if (! PaginaPorCursor::pedida($request->query())) {
            return response()->json(['ofertas' => $ofertas]);
        }

        $datos = $request->validate(PaginaPorCursor::reglas());
        $pagina = PaginaPorCursor::deLista($ofertas, fn (array $fila): int => (int) $fila['id'], PaginaPorCursor::limite($datos), $datos['cursor'] ?? null);

        return response()->json(['ofertas' => $pagina['filas'], 'siguiente_cursor' => $pagina['siguiente_cursor']]);
    }

    #[OA\Get(
        path: '/api/ofertas/{id}',
        operationId: 'verOferta',
        description: 'Una oferta de la negociación, para su proveedor o para el cliente de la solicitud. Otra cuenta recibe 404.',
        summary: 'Detalle de una oferta',
        security: [['tokenDispositivo' => []]],
        tags: ['Ofertas'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'La oferta.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no negocia.'),
            new OA\Response(response: 404, description: 'No existe o es de otra cuenta.'),
        ],
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $lado = $this->lado($request);

        try {
            return response()->json(['oferta' => $this->consultar->una($lado, $this->usuarioId(), $id)]);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }
    }

    #[OA\Post(
        path: '/api/ofertas/{id}/contraofertar',
        operationId: 'contraofertarOferta',
        description: 'Responde a la oferta vigente de la contraparte con otro precio por hectárea: la oferta anterior pasa a `reemplazada` y se crea la siguiente (`numero + 1`), vigente para la otra parte. La oferta número 5 es definitiva y ya no admite contraoferta. Idempotente por `uuid_cliente` (opcional).',
        summary: 'Contraofertar',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['precio_ha'],
                properties: [
                    new OA\Property(property: 'precio_ha', type: 'string', example: '122'),
                    new OA\Property(property: 'nota', type: 'string', nullable: true),
                    new OA\Property(property: 'justificacion_precio', description: 'Opcional, hasta 500 caracteres: por qué propones ese precio. Lo ve la contraparte.', type: 'string', nullable: true),
                    new OA\Property(property: 'uuid_cliente', type: 'string', format: 'uuid', nullable: true),
                ],
                type: 'object',
            ),
        ),
        tags: ['Ofertas'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'La oferta nueva.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 200, description: 'Reintento con el mismo `uuid_cliente`.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`proveedor_no_habilitado` también si otra cuenta del mismo equipo está sancionada (ADR 0058). El rol del token no negocia, o la cuenta todavía no está aprobada (`cuenta_no_aprobada`, ADR 0046) o tiene una suspensión confirmada (`cuenta_restringida`, ADR 0058). Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`).', content: new OA\JsonContent(ref: '#/components/schemas/CuentaNoAprobada')),
            new OA\Response(response: 404, description: 'No existe o es de otra cuenta.'),
            new OA\Response(response: 409, description: 'La oferta ya no está vigente, no es su turno o es definitiva. `otra_parte_no_disponible`: no se puede contraofertar a la otra parte. `operador_con_trabajo` (solo al operador): su trabajo en marcha no le deja tomar este (ADR 0118).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Precio inválido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function contraofertar(ContraofertarRequest $request, int $id): JsonResponse
    {
        $lado = $this->lado($request);

        try {
            [$oferta, $creada] = $this->negociar->contraofertar($lado, $this->usuarioId(), $id, (string) $request->validated('precio_ha'), $request->validated('nota'), $request->validated('uuid_cliente'), $request->validated('justificacion_precio'));
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['oferta' => Presentacion::oferta($oferta)], $creada ? 201 : 200);
    }

    #[OA\Post(
        path: '/api/ofertas/{id}/aceptar',
        operationId: 'aceptarOferta',
        description: 'Acepta la oferta vigente de la contraparte (el cliente acepta una oferta del proveedor; el proveedor acepta la contraoferta del cliente). Es atómico sobre la solicitud: adjudica, fija el precio acordado y el monto estimado, cierra las demás ofertas vigentes de la solicitud, retira las otras ofertas vigentes del operador (`no_disponible`) y abre el contacto y el chat. '
            .'Dos aceptaciones simultáneas de ofertas distintas dejan una `aceptada` y la otra con 409 `solicitud_ya_adjudicada`. Aceptar dos veces la misma oferta devuelve la misma oferta.',
        summary: 'Aceptar una oferta',
        security: [['tokenDispositivo' => []]],
        tags: ['Ofertas'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Oferta aceptada: la solicitud queda `adjudicada`.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: '`proveedor_no_habilitado` también si otra cuenta del mismo equipo está sancionada (ADR 0058). El rol del token no negocia, o la cuenta todavía no está aprobada (`cuenta_no_aprobada`, ADR 0046) o tiene una suspensión confirmada (`cuenta_restringida`, ADR 0058). Con la aceptación única pendiente, `aceptacion_pendiente` (ADR 0108; el cuerpo es `AceptacionPendiente`).', content: new OA\JsonContent(ref: '#/components/schemas/CuentaNoAprobada')),
            new OA\Response(response: 404, description: 'No existe o es de otra cuenta.'),
            new OA\Response(response: 409, description: '`oferta_no_vigente`, `solicitud_ya_adjudicada`, `equipo_no_disponible`, `no_es_su_turno`, `solicitud_no_abierta`, `otra_parte_no_disponible` u `operador_con_trabajo` (solo al operador, ADR 0118).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function aceptar(Request $request, int $id): JsonResponse
    {
        $lado = $this->lado($request);

        try {
            $oferta = $this->negociar->aceptar($lado, $this->usuarioId(), $id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['oferta' => Presentacion::oferta($oferta)]);
    }

    #[OA\Post(
        path: '/api/ofertas/{id}/rechazar',
        operationId: 'rechazarOferta',
        description: 'Rechaza la oferta vigente de la contraparte: cierra la negociación y el proveedor no puede abrir otra en esa solicitud. Si era la última vigente, la solicitud vuelve a `abierta`.',
        summary: 'Rechazar una oferta',
        security: [['tokenDispositivo' => []]],
        tags: ['Ofertas'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Oferta rechazada.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no negocia.'),
            new OA\Response(response: 404, description: 'No existe o es de otra cuenta.'),
            new OA\Response(response: 409, description: 'La oferta ya no está vigente o no es su turno.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function rechazar(Request $request, int $id): JsonResponse
    {
        $lado = $this->lado($request);

        try {
            $oferta = $this->negociar->rechazar($lado, $this->usuarioId(), $id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['oferta' => Presentacion::oferta($oferta)]);
    }

    #[OA\Post(
        path: '/api/ofertas/{id}/retirar',
        operationId: 'retirarOferta',
        description: 'El autor retira su oferta mientras sigue vigente. Si era la última vigente, la solicitud vuelve a `abierta`. Un proveedor que retira puede abrir otra negociación mientras la solicitud siga abierta.',
        summary: 'Retirar una oferta propia',
        security: [['tokenDispositivo' => []]],
        tags: ['Ofertas'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Oferta retirada.', content: new OA\JsonContent(required: ['oferta'], properties: [new OA\Property(property: 'oferta', ref: '#/components/schemas/Oferta')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no negocia.'),
            new OA\Response(response: 404, description: 'No existe o es de otra cuenta.'),
            new OA\Response(response: 409, description: 'La oferta ya no está vigente o no es del solicitante.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function retirar(Request $request, int $id): JsonResponse
    {
        $lado = $this->lado($request);

        try {
            $oferta = $this->negociar->retirar($lado, $this->usuarioId(), $id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['oferta' => Presentacion::oferta($oferta)]);
    }
}
