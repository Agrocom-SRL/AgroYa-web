<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Solicitudes\Aplicacion\ConsultarConsecuenciaDeRescision;
use App\Dominios\Solicitudes\Aplicacion\MarcarTrabajoIniciado;
use App\Dominios\Solicitudes\Aplicacion\ReprogramarInicio;
use App\Dominios\Solicitudes\Aplicacion\RescindirDeComunAcuerdo;
use App\Dominios\Solicitudes\Aplicacion\RescindirSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\SolicitudServicioResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * El trabajo adjudicado, de las dos partes (ADR 0058): la consecuencia exacta de rescindir antes de confirmar, «Trabajo
 * iniciado», reprogramar el inicio y terminar de común acuerdo. Adaptador delgado: las reglas viven en los casos de uso y un
 * id ajeno es 404 (invariante 5 de CLAUDE.md). Sirve al cliente y al proveedor: el lado lo decide la cuenta, no el cuerpo.
 */
#[OA\Tag(name: 'Trabajo', description: 'El trabajo adjudicado: vista previa de la consecuencia de rescindir, «Trabajo iniciado», reprogramar el inicio y terminar de común acuerdo (ADR 0058). Las dos partes.')]
#[OA\Schema(
    schema: 'ConsecuenciaDeRescision',
    title: 'Consecuencia de rescindir',
    description: 'Lo que pasa si se rescinde ahora con una causa, calculado por el servidor. La app lo muestra tal cual, sin replicar la regla.',
    required: ['tramo', 'peso', 'puntos', 'causa', 'estado', 'promedio_actual', 'promedio_resultante', 'puntos_90d_actual', 'puntos_90d_resultante', 'nivel_actual', 'nivel_resultante', 'propone_suspension', 'horas_para_evidencia', 'version_consecuencia'],
    properties: [
        new OA\Property(property: 'tramo', type: 'string', enum: ['gracia', 'anticipada', 'cercana', 'iniciada', 'sin_tramo'], example: 'cercana'),
        new OA\Property(property: 'peso', description: 'Calificaciones de 1 estrella que suma al promedio de quien rescinde.', type: 'integer', example: 2),
        new OA\Property(property: 'puntos', description: 'Puntos de reincidencia que suma si la penalización queda firme.', type: 'integer', example: 2),
        new OA\Property(property: 'causa', type: 'string', enum: ['propia', 'fuerza_mayor', 'incumplimiento_contraparte'], example: 'propia'),
        new OA\Property(property: 'estado', description: '`firme` suma sus puntos ya; `provisional` cuenta en el promedio pero no en los puntos hasta que un administrador decida.', type: 'string', enum: ['firme', 'provisional'], example: 'firme'),
        new OA\Property(property: 'promedio_actual', type: 'string', example: '4.60'),
        new OA\Property(property: 'promedio_resultante', type: 'string', example: '4.30'),
        new OA\Property(property: 'puntos_90d_actual', type: 'integer', example: 4),
        new OA\Property(property: 'puntos_90d_resultante', type: 'integer', example: 6),
        new OA\Property(property: 'nivel_actual', type: 'string', enum: ['ninguno', 'aviso', 'prioridad_baja', 'suspension_propuesta', 'revision'], example: 'prioridad_baja'),
        new OA\Property(property: 'nivel_resultante', type: 'string', enum: ['ninguno', 'aviso', 'prioridad_baja', 'suspension_propuesta', 'revision'], example: 'suspension_propuesta'),
        new OA\Property(property: 'propone_suspension', description: 'Con esos puntos el sistema propondría una suspensión de 14 días (o la revisión de un administrador). La confirma un administrador: no es automática.', type: 'boolean', example: true),
        new OA\Property(property: 'horas_para_evidencia', description: 'Horas para subir evidencia si la penalización es provisional; 0 si es firme.', type: 'integer', example: 0),
        new OA\Property(property: 'version_consecuencia', description: 'Se envía en `POST /rescindir` para que el servidor confirme que no cambió.', type: 'string', example: 'a1b2c3d4e5f60718'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ReprogramacionPendiente',
    title: 'Propuesta de nuevo inicio',
    description: 'Una parte propuso un rango de inicio nuevo y la otra tiene hasta `vence_en` (48 h) para aceptar o rechazar.',
    required: ['id', 'propuesta_por', 'inicio_desde', 'inicio_hasta', 'vence_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'propuesta_por', type: 'string', enum: ['cliente', 'proveedor']),
        new OA\Property(property: 'inicio_desde', type: 'string', format: 'date'),
        new OA\Property(property: 'inicio_hasta', type: 'string', format: 'date'),
        new OA\Property(property: 'motivo', type: 'string', nullable: true),
        new OA\Property(property: 'vence_en', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'RescisionMutuaPendiente',
    title: 'Propuesta de terminar de común acuerdo',
    description: 'Una parte propuso terminar el trabajo sin penalización y la otra tiene hasta `vence_en` (48 h) para confirmar o rechazar.',
    required: ['id', 'propuesta_por', 'motivo', 'vence_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'propuesta_por', type: 'string', enum: ['cliente', 'proveedor']),
        new OA\Property(property: 'motivo', type: 'string'),
        new OA\Property(property: 'vence_en', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
final class TrabajoController
{
    private const PERMISO_CLIENTE = 'solicitudes.solicitud.gestionar';

    private const PERMISO_PROVEEDOR = 'negociacion.oferta.proveedor';

    public function __construct(
        private readonly ConsultarConsecuenciaDeRescision $consecuencia,
        private readonly MarcarTrabajoIniciado $iniciar,
        private readonly ReprogramarInicio $reprogramar,
        private readonly RescindirDeComunAcuerdo $mutuo,
        private readonly IdentidadOperarioToken $identidad,
    ) {}

    #[OA\Get(
        path: '/api/solicitudes/{id}/rescision/consecuencia',
        operationId: 'consecuenciaDeRescindir',
        description: 'La consecuencia exacta de rescindir el trabajo ahora, por cada causa, antes de confirmar (ADR 0058, punto 8): tramo, peso en el promedio, puntos de reincidencia, promedio resultante y nivel resultante. Solo lee; no registra nada. La app muestra el texto de esta respuesta y envía la `version_consecuencia` de la causa elegida en `POST /rescindir`.',
        summary: 'Ver la consecuencia de rescindir',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'La consecuencia por causa.', content: new OA\JsonContent(required: ['parte', 'inicio_desde', 'inicio_hasta', 'trabajo_iniciado', 'consecuencias'], properties: [
                new OA\Property(property: 'parte', description: 'De qué lado del trabajo es la cuenta.', type: 'string', enum: ['cliente', 'proveedor']),
                new OA\Property(property: 'inicio_desde', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'inicio_hasta', type: 'string', format: 'date', nullable: true),
                new OA\Property(property: 'trabajo_iniciado', type: 'boolean'),
                new OA\Property(property: 'consecuencias', description: 'Una consecuencia por causa: `propia`, `fuerza_mayor` e `incumplimiento_contraparte`.', properties: [
                    new OA\Property(property: 'propia', ref: '#/components/schemas/ConsecuenciaDeRescision'),
                    new OA\Property(property: 'fuerza_mayor', ref: '#/components/schemas/ConsecuenciaDeRescision'),
                    new OA\Property(property: 'incumplimiento_contraparte', ref: '#/components/schemas/ConsecuenciaDeRescision'),
                ], type: 'object'),
            ], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: 'La solicitud ya no está `adjudicada` ni `en_ejecucion`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function consecuencia(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        return $this->responder(fn (): JsonResponse => response()->json($this->consecuencia->ejecutar($this->usuarioId(), $id)));
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/iniciado',
        operationId: 'marcarTrabajoIniciado',
        description: 'Cualquiera de las dos partes marca «Trabajo iniciado» a mano (ADR 0058): la solicitud pasa de `adjudicada` a `en_ejecucion` con `iniciada_en` e `iniciada_por`, y se avisa a la otra. El sistema nunca lo marca porque llegó la fecha. Desde ahí rescindir cae en el tramo `iniciada`. Sin cuerpo.',
        summary: 'Marcar «Trabajo iniciado»',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El trabajo, `en_ejecucion`.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: '`ya_iniciada` o `estado_no_permite_iniciar`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function iniciado(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        return $this->responder(fn (): JsonResponse => response()->json(['solicitud' => new SolicitudServicioResource($this->iniciar->ejecutar($this->usuarioId(), $id))]));
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/reprogramar',
        operationId: 'proponerReprogramacion',
        description: 'Cualquiera de las partes propone un rango de inicio nuevo (mover o alargar) con el trabajo adjudicado y sin iniciar (ADR 0058, punto 2). La otra acepta o rechaza en 48 h con `POST /reprogramacion/aceptar` o `/rechazar`. Aceptado, `inicio_desde` e `inicio_hasta` cambian sin penalización; rechazado o vencido sigue el rango vigente. Una propuesta a la vez; se ve en `reprogramacion_pendiente` del trabajo. También fija el rango de un trabajo que no lo tenía.',
        summary: 'Proponer otra fecha de inicio',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['inicio_desde', 'inicio_hasta'], properties: [
            new OA\Property(property: 'inicio_desde', type: 'string', format: 'date', example: '2026-12-15'),
            new OA\Property(property: 'inicio_hasta', description: 'No antes de `inicio_desde` ni en el pasado.', type: 'string', format: 'date', example: '2026-12-31'),
            new OA\Property(property: 'motivo', description: 'Opcional, hasta 500 caracteres.', type: 'string', nullable: true, example: 'Todavía no llovió lo suficiente para la siembra.'),
        ], type: 'object')),
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'La propuesta quedó pendiente.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: '`estado_no_permite_reprogramar` o `reprogramacion_pendiente`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Rango inválido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function reprogramar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);
        $datos = $request->validate([
            'inicio_desde' => ['required', 'date_format:Y-m-d'],
            'inicio_hasta' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['nullable', 'string', 'max:'.ReprogramarInicio::MOTIVO_MAX],
        ]);

        return $this->responder(function () use ($datos, $id): JsonResponse {
            $solicitud = $this->reprogramar->proponer($this->usuarioId(), $id, $datos['inicio_desde'], $datos['inicio_hasta'], $datos['motivo'] ?? null);

            return response()->json(['solicitud' => new SolicitudServicioResource($solicitud)], 201);
        });
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/reprogramacion/aceptar',
        operationId: 'aceptarReprogramacion',
        description: 'La parte que NO propuso acepta el nuevo rango de inicio (dentro de las 48 h): el rango del trabajo cambia, sin penalización. Sin cuerpo.',
        summary: 'Aceptar el nuevo inicio',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El trabajo con el rango nuevo.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: '`sin_reprogramacion_pendiente`, `propuesta_propia` o `propuesta_vencida`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function aceptarReprogramacion(Request $request, int $id): JsonResponse
    {
        return $this->responderReprogramacion($request, $id, true);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/reprogramacion/rechazar',
        operationId: 'rechazarReprogramacion',
        description: 'La parte que NO propuso rechaza el nuevo rango: sigue el rango vigente. Sin cuerpo.',
        summary: 'Rechazar el nuevo inicio',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El trabajo, con el rango vigente.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: '`sin_reprogramacion_pendiente`, `propuesta_propia` o `propuesta_vencida`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function rechazarReprogramacion(Request $request, int $id): JsonResponse
    {
        return $this->responderReprogramacion($request, $id, false);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/rescision-mutua',
        operationId: 'proponerRescisionMutua',
        description: 'Una parte propone terminar el trabajo de común acuerdo (ADR 0058, punto 5), con motivo de 10 a 500 caracteres. La otra confirma o rechaza en 48 h con `POST /rescision-mutua/aceptar` o `/rechazar`. Confirmado, la solicitud queda `cancelada` con `rescindida_por: mutuo`, sin penalización para nadie y sin plazo de calificación. Si no confirma, quien propuso puede rescindir por la vía normal.',
        summary: 'Proponer terminar de común acuerdo',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['motivo'], properties: [new OA\Property(property: 'motivo', type: 'string', minLength: 10, maxLength: 500, example: 'Acordamos no hacer este trabajo por el cambio de cultivo.')], type: 'object')),
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'La propuesta quedó pendiente.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: '`estado_no_permite_rescindir` o `rescision_mutua_pendiente`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Falta el motivo o no tiene entre 10 y 500 caracteres.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function proponerMutua(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:'.RescindirSolicitud::MOTIVO_MIN, 'max:'.RescindirSolicitud::MOTIVO_MAX]]);

        return $this->responder(function () use ($datos, $id): JsonResponse {
            return response()->json(['solicitud' => new SolicitudServicioResource($this->mutuo->proponer($this->usuarioId(), $id, $datos['motivo']))], 201);
        });
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/rescision-mutua/aceptar',
        operationId: 'aceptarRescisionMutua',
        description: 'La parte que NO propuso confirma terminar de común acuerdo: el trabajo queda `cancelada` con `rescindida_por: mutuo`, sin penalización. Sin cuerpo.',
        summary: 'Confirmar terminar de común acuerdo',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El trabajo rescindido de mutuo acuerdo.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: '`sin_rescision_mutua_pendiente`, `propuesta_propia` o `propuesta_vencida`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function aceptarMutua(Request $request, int $id): JsonResponse
    {
        return $this->responderMutua($request, $id, true);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/rescision-mutua/rechazar',
        operationId: 'rechazarRescisionMutua',
        description: 'La parte que NO propuso rechaza terminar de común acuerdo: el trabajo sigue. Sin cuerpo.',
        summary: 'Rechazar terminar de común acuerdo',
        security: [['tokenDispositivo' => []]],
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El trabajo sigue vigente.', content: new OA\JsonContent(required: ['solicitud'], properties: [new OA\Property(property: 'solicitud', ref: '#/components/schemas/SolicitudServicio')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o la cuenta no es parte del trabajo.'),
            new OA\Response(response: 409, description: '`sin_rescision_mutua_pendiente`, `propuesta_propia` o `propuesta_vencida`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
        ],
    )]
    public function rechazarMutua(Request $request, int $id): JsonResponse
    {
        return $this->responderMutua($request, $id, false);
    }

    private function responderReprogramacion(Request $request, int $id, bool $aceptar): JsonResponse
    {
        $this->exigirPermiso($request);

        return $this->responder(function () use ($id, $aceptar): JsonResponse {
            return response()->json(['solicitud' => new SolicitudServicioResource($this->reprogramar->responder($this->usuarioId(), $id, $aceptar))]);
        });
    }

    private function responderMutua(Request $request, int $id, bool $aceptar): JsonResponse
    {
        $this->exigirPermiso($request);

        return $this->responder(fn (): JsonResponse => response()->json(['solicitud' => new SolicitudServicioResource($this->mutuo->responder($this->usuarioId(), $id, $aceptar))]));
    }

    /** @param  callable(): JsonResponse  $accion */
    private function responder(callable $accion): JsonResponse
    {
        try {
            return $accion();
        } catch (EstadoNoPermiteAccion $excepcion) {
            return response()->json([
                'message' => $excepcion->getMessage(),
                'codigo' => $excepcion->codigo,
                ...($excepcion->detalle === null ? [] : ['consecuencia' => $excepcion->detalle]),
            ], 409);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }

    private function exigirPermiso(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO_CLIENTE) || $this->identidad->tienePermiso($request, self::PERMISO_PROVEEDOR), 403, __('aprobacion.errores.sin_permiso'));
    }
}
