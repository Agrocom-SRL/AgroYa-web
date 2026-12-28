<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Soporte\Aplicacion\AbrirTicket;
use App\Dominios\Soporte\Aplicacion\AgregarMensajeDeTicket;
use App\Dominios\Soporte\Aplicacion\CerrarTicket;
use App\Dominios\Soporte\Aplicacion\ConsultarTickets;
use App\Dominios\Soporte\Aplicacion\ReabrirTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Http\Requests\CapturasDeTicket;
use App\Dominios\Soporte\Infraestructura\Http\Requests\CrearTicketRequest;
use App\Dominios\Soporte\Infraestructura\Http\Requests\MensajeDeTicketRequest;
use App\Dominios\Soporte\Infraestructura\Http\Resources\TicketResource;
use App\Dominios\Soporte\Infraestructura\Http\RespuestaDeTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tickets de soporte (ADR 0057): la persona le escribe a soporte desde su app (cliente u operador), sigue el
 * hilo y responde. Las dos apps comparten la superficie; basta una cuenta de app con el permiso
 * `soporte.ticket.gestionar` (también la no aprobada: soporte es su camino). Requiere red. Adaptador delgado
 * (ADR 0008): el alcance (solo lo suyo, un ticket ajeno es 404, invariante 5 de CLAUDE.md) y las reglas viven en
 * los casos de uso.
 */
#[OA\Tag(
    name: 'Soporte',
    description: 'Tickets de soporte: consulta, problema técnico, queja o sugerencia, con capturas opcionales. Soporte responde desde el panel y avisas en la campana (`ticket_respondido`). No es el reclamo de un servicio entre partes (`/api/reclamos`).',
)]
final class TicketsController
{
    private const PERMISO = 'soporte.ticket.gestionar';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly AbrirTicket $apertura,
        private readonly ConsultarTickets $consultar,
        private readonly AgregarMensajeDeTicket $conversacion,
        private readonly CerrarTicket $cierre,
        private readonly ReabrirTicket $reapertura,
    ) {}

    #[OA\Post(
        path: '/api/soporte/tickets',
        operationId: 'abrirTicketDeSoporte',
        description: 'Abre un ticket de soporte. JSON, o multipart si lleva `capturas[]` (imágenes jpg, png o webp; límites en `GET /api/medios/limites`, categoría `soporte_ticket`). '
            .'`app` es opcional y, si viene, debe ser la de la cuenta (`cliente` u `operador`). `solicitud_id` solo puede ser un servicio tuyo. Máximo 5 tickets sin cerrar por cuenta (429) y 10 envíos por hora.',
        summary: 'Abrir un ticket de soporte',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\JsonContent(
                    required: ['categoria', 'asunto', 'detalle'],
                    properties: [
                        new OA\Property(property: 'categoria', type: 'string', enum: ['consulta', 'problema_tecnico', 'queja', 'sugerencia'], example: 'problema_tecnico', description: '`reclamo` ya no se acepta (422): el reclamo sobre un trabajo se abre con «Reportar un problema» del trabajo.'),
                        new OA\Property(property: 'asunto', type: 'string', example: 'No me carga el mapa'),
                        new OA\Property(property: 'detalle', type: 'string', example: 'Desde ayer el mapa se queda en blanco al abrir la pantalla de solicitudes.'),
                        new OA\Property(property: 'app', type: 'string', enum: ['cliente', 'operador'], nullable: true),
                        new OA\Property(property: 'version_app', type: 'string', nullable: true, example: '1.4.2'),
                        new OA\Property(property: 'solicitud_id', type: 'integer', nullable: true, example: 31),
                    ],
                    type: 'object',
                ),
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['categoria', 'asunto', 'detalle'],
                        properties: [
                            new OA\Property(property: 'categoria', type: 'string'),
                            new OA\Property(property: 'asunto', type: 'string'),
                            new OA\Property(property: 'detalle', type: 'string'),
                            new OA\Property(property: 'app', type: 'string'),
                            new OA\Property(property: 'version_app', type: 'string'),
                            new OA\Property(property: 'solicitud_id', type: 'integer'),
                            new OA\Property(property: 'capturas', type: 'array', items: new OA\Items(type: 'string', format: 'binary')),
                        ],
                        type: 'object',
                    ),
                ),
            ],
        ),
        tags: ['Soporte'],
        responses: [
            new OA\Response(response: 201, description: 'Ticket abierto.', content: new OA\JsonContent(required: ['ticket'], properties: [new OA\Property(property: 'ticket', ref: '#/components/schemas/TicketDeSoporte')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no escribe a soporte.'),
            new OA\Response(response: 404, description: 'El servicio indicado no es tuyo.'),
            new OA\Response(response: 422, description: 'Datos inválidos, capturas de más, muy pesadas o que el servidor no puede procesar, o `app` que no es la de la cuenta.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
            new OA\Response(response: 429, description: 'Demasiados tickets sin cerrar o demasiados envíos seguidos.'),
        ],
    )]
    public function store(CrearTicketRequest $request): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $ticket = $this->apertura->ejecutar(
                $this->usuarioId(),
                (string) $request->validated('categoria'),
                (string) $request->validated('asunto'),
                (string) $request->validated('detalle'),
                $request->validated('app'),
                $request->validated('version_app'),
                $request->validated('solicitud_id') === null ? null : (int) $request->validated('solicitud_id'),
                CapturasDeTicket::de($request),
            );
            $ticket = $this->consultar->uno($this->usuarioId(), $ticket->id);
        } catch (TicketInvalido $excepcion) {
            return RespuestaDeTicket::de($excepcion);
        }

        return response()->json(['ticket' => (new TicketResource($ticket))->resolve($request)], 201);
    }

    #[OA\Get(
        path: '/api/soporte/tickets',
        operationId: 'listarTicketsDeSoporte',
        description: 'Tus tickets de soporte, del más nuevo al más viejo, sin el hilo. `estado` filtra por un estado exacto.',
        summary: 'Mis tickets de soporte',
        security: [['tokenDispositivo' => []]],
        tags: ['Soporte'],
        parameters: [
            new OA\Parameter(name: 'estado', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['abierto', 'en_atencion', 'respondido', 'cerrado'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Página de tickets.',
                content: new OA\JsonContent(
                    required: ['tickets', 'pagina', 'paginas', 'total'],
                    properties: [
                        new OA\Property(property: 'tickets', type: 'array', items: new OA\Items(ref: '#/components/schemas/TicketDeSoporte')),
                        new OA\Property(property: 'pagina', type: 'integer', example: 1),
                        new OA\Property(property: 'paginas', type: 'integer', example: 1),
                        new OA\Property(property: 'total', type: 'integer', example: 2),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no ve tickets de soporte.'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $pagina = $this->consultar->propios($this->usuarioId(), $request->query('estado') === null ? null : (string) $request->query('estado'), max(1, (int) $request->query('page', 1)));
        } catch (TicketInvalido $excepcion) {
            return RespuestaDeTicket::de($excepcion);
        }

        return response()->json([
            'tickets' => TicketResource::collection($pagina->getCollection())->resolve($request),
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->lastPage(),
            'total' => $pagina->total(),
        ]);
    }

    #[OA\Get(
        path: '/api/soporte/tickets/{id}',
        operationId: 'verTicketDeSoporte',
        description: 'Un ticket tuyo con su hilo y sus capturas. Uno de otra cuenta responde 404.',
        summary: 'Detalle de un ticket de soporte',
        security: [['tokenDispositivo' => []]],
        tags: ['Soporte'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El ticket.', content: new OA\JsonContent(required: ['ticket'], properties: [new OA\Property(property: 'ticket', ref: '#/components/schemas/TicketDeSoporte')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no ve tickets de soporte.'),
            new OA\Response(response: 404, description: 'No existe o no es tuyo.'),
        ],
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $ticket = $this->consultar->uno($this->usuarioId(), $id);
        } catch (TicketInvalido $excepcion) {
            return RespuestaDeTicket::de($excepcion);
        }

        return response()->json(['ticket' => (new TicketResource($ticket))->resolve($request)]);
    }

    #[OA\Post(
        path: '/api/soporte/tickets/{id}/mensajes',
        operationId: 'responderTicketDeSoporte',
        description: 'Escribe en el hilo de un ticket que no está cerrado: tu respuesta a soporte, con capturas opcionales (multipart con `capturas[]`). Si soporte había respondido, el ticket vuelve a `en_atencion`. Uno cerrado se reabre (`/reabrir`), no admite mensajes.',
        summary: 'Responder en un ticket de soporte',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\JsonContent(required: ['texto'], properties: [new OA\Property(property: 'texto', type: 'string', example: 'Ya actualicé la app y sigue igual')], type: 'object'),
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['texto'],
                        properties: [
                            new OA\Property(property: 'texto', type: 'string'),
                            new OA\Property(property: 'capturas', type: 'array', items: new OA\Items(type: 'string', format: 'binary')),
                        ],
                        type: 'object',
                    ),
                ),
            ],
        ),
        tags: ['Soporte'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Mensaje guardado; devuelve el ticket con su hilo.', content: new OA\JsonContent(required: ['ticket'], properties: [new OA\Property(property: 'ticket', ref: '#/components/schemas/TicketDeSoporte')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no escribe a soporte.'),
            new OA\Response(response: 404, description: 'No existe o no es tuyo.'),
            new OA\Response(response: 409, description: 'El ticket está cerrado.'),
            new OA\Response(response: 422, description: 'Falta el texto o las capturas no son válidas.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function mensaje(MensajeDeTicketRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $this->conversacion->comoPersona($this->usuarioId(), $id, (string) $request->validated('texto'), CapturasDeTicket::de($request));
            $ticket = $this->consultar->uno($this->usuarioId(), $id);
        } catch (TicketInvalido $excepcion) {
            return RespuestaDeTicket::de($excepcion);
        }

        return response()->json(['ticket' => (new TicketResource($ticket))->resolve($request)], 201);
    }

    #[OA\Post(
        path: '/api/soporte/tickets/{id}/cerrar',
        operationId: 'cerrarTicketDeSoporte',
        description: 'Cierras tu ticket porque ya quedó resuelto. Cerrar dos veces devuelve el mismo ticket. Puedes reabrirlo durante 14 días (`reabrible_hasta`); un ticket respondido que no contestas en 7 días se cierra solo.',
        summary: 'Cerrar un ticket de soporte',
        security: [['tokenDispositivo' => []]],
        tags: ['Soporte'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Ticket cerrado.', content: new OA\JsonContent(required: ['ticket'], properties: [new OA\Property(property: 'ticket', ref: '#/components/schemas/TicketDeSoporte')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona tickets de soporte.'),
            new OA\Response(response: 404, description: 'No existe o no es tuyo.'),
        ],
    )]
    public function cerrar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $this->cierre->comoPersona($this->usuarioId(), $id);
            $ticket = $this->consultar->uno($this->usuarioId(), $id);
        } catch (TicketInvalido $excepcion) {
            return RespuestaDeTicket::de($excepcion);
        }

        return response()->json(['ticket' => (new TicketResource($ticket))->resolve($request)]);
    }

    #[OA\Post(
        path: '/api/soporte/tickets/{id}/reabrir',
        operationId: 'reabrirTicketDeSoporte',
        description: 'Reabres un ticket cerrado, durante 14 días desde que se cerró y si tienes menos de 5 tickets sin cerrar. Vuelve a `abierto` para que soporte lo retome.',
        summary: 'Reabrir un ticket de soporte',
        security: [['tokenDispositivo' => []]],
        tags: ['Soporte'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Ticket reabierto.', content: new OA\JsonContent(required: ['ticket'], properties: [new OA\Property(property: 'ticket', ref: '#/components/schemas/TicketDeSoporte')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona tickets de soporte.'),
            new OA\Response(response: 404, description: 'No existe o no es tuyo.'),
            new OA\Response(response: 409, description: 'El ticket no está cerrado.'),
            new OA\Response(response: 422, description: 'Pasó el plazo para reabrirlo: abre un ticket nuevo.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
            new OA\Response(response: 429, description: 'Ya tienes el máximo de tickets sin cerrar.'),
        ],
    )]
    public function reabrir(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $this->reapertura->comoPersona($this->usuarioId(), $id);
            $ticket = $this->consultar->uno($this->usuarioId(), $id);
        } catch (TicketInvalido $excepcion) {
            return RespuestaDeTicket::de($excepcion);
        }

        return response()->json(['ticket' => (new TicketResource($ticket))->resolve($request)]);
    }

    #[OA\Get(
        path: '/api/soporte/adjuntos/{id}/archivo',
        operationId: 'descargarCapturaDeTicket',
        description: 'La captura de un ticket tuyo. Se sirve del disco privado, nunca por una URL pública.',
        summary: 'Descargar una captura de un ticket',
        security: [['tokenDispositivo' => []]],
        tags: ['Soporte'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'variante', in: 'query', required: false, description: 'Tamaño: `miniatura` o `media` (derivados reducidos) u `original` (por omisión). Si el derivado aún no se generó, se entrega el original.', schema: new OA\Schema(type: 'string', enum: ['miniatura', 'media', 'original'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'La imagen.', content: new OA\MediaType(mediaType: 'image/jpeg', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no ve tickets de soporte.'),
            new OA\Response(response: 404, description: 'No existe, no es tuya o el archivo ya no está.'),
        ],
    )]
    public function archivo(Request $request, int $id): BinaryFileResponse|JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            [, $ruta] = $this->consultar->adjunto($this->usuarioId(), $id, VarianteDeMedio::desde($request->query('variante')));
        } catch (TicketInvalido $excepcion) {
            return RespuestaDeTicket::de($excepcion);
        }

        return response()->file($ruta, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600']);
    }

    private function exigirPermiso(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO), 403, __('aprobacion.errores.sin_permiso'));
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }
}
