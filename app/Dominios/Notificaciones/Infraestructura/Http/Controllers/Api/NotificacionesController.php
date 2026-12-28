<?php

namespace App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Aplicacion\PaginaPorCursor;
use App\Dominios\Notificaciones\Aplicacion\MarcarTodasLeidas;
use App\Dominios\Notificaciones\Dominio\CanalPush;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;
use App\Dominios\Notificaciones\Infraestructura\TextoDeAviso;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

/**
 * Avisos de la cuenta del token para las apps (especificación §12, canal
 * in-app): aprobaciones, rechazos, suspensiones y documentos por vencer de los
 * proveedores, entre otros. Solo se lee y se marca leído lo propio: el alcance
 * sale siempre de la cuenta autenticada, y un id ajeno es 404 (invariante 5).
 */
#[OA\Tag(
    name: 'Notificaciones',
    description: 'Avisos in-app de la cuenta (ADR 0025): el panel los ve en la campana; las apps, por esta API.',
)]
final class NotificacionesController
{
    private const LIMITE = 50;

    #[OA\Get(
        path: '/api/notificaciones',
        operationId: 'listarNotificaciones',
        description: 'Los avisos más recientes de la cuenta (hasta 50), los no leídos primero y después por fecha. El texto sale ya '
            .'armado en español. `no_leidas` cuenta todas las pendientes de la cuenta, aunque no entren en la lista. '
            .'Con `cursor` o `limite` la lista se pagina por cursor opaco, de la más nueva a la más vieja (sin agrupar los no leídos primero, para que el cursor no repita ni salte avisos) y agrega `siguiente_cursor`; sin ninguno responde como antes.',
        summary: 'Mis avisos',
        security: [['tokenDispositivo' => []]],
        tags: ['Notificaciones'],
        parameters: [
            new OA\Parameter(name: 'cursor', in: 'query', required: false, description: 'Cursor opaco (`siguiente_cursor` de la respuesta anterior). Con `cursor` o `limite` la lista se pagina; sin ninguno responde como antes.', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'limite', in: 'query', required: false, description: 'Filas por página: 20 por defecto, máximo 50.', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 20)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Avisos de la cuenta.',
                content: new OA\JsonContent(
                    required: ['data', 'no_leidas'],
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                required: ['id', 'tipo', 'titulo', 'recurso_tipo', 'recurso_id', 'leida', 'creada_en'],
                                properties: [
                                    new OA\Property(property: 'id', type: 'integer', example: 71),
                                    new OA\Property(property: 'tipo', description: 'Tipo del aviso. Entre ellos, `reclamo_respondido` (soporte escribió en un reclamo; `recurso_tipo` solicitud, `recurso_id` la solicitud y `datos.reclamo_id`), `reporte_revisado` (soporte revisó un reporte del chat de quien lo lee; `recurso_tipo` solicitud, sin la resolución), `dron_principal_cambiado` (el dron principal dejó de estar aprobado y el sistema puso otro; `recurso_tipo` dron, `recurso_id` el nuevo principal, ADR 0105) y `solicitud_republicada` (el proveedor dio de baja su cuenta, rescindió el trabajo y el cliente ve republicada su solicitud; `recurso_id` sigue siendo la rescindida y `datos.solicitud_republicada_en` trae el id de la copia nueva, ya publicada).', type: 'string', example: 'sujeto_aprobado'),
                                    new OA\Property(property: 'titulo', type: 'string', example: 'El proveedor «Fumigaciones del Oriente SRL» fue aprobado.'),
                                    new OA\Property(property: 'recurso_tipo', type: 'string', example: 'proveedor'),
                                    new OA\Property(property: 'recurso_id', type: 'integer', example: 12),
                                    new OA\Property(property: 'leida', type: 'boolean', example: false),
                                    new OA\Property(property: 'creada_en', type: 'string', format: 'date-time'),
                                    new OA\Property(property: 'datos', description: 'Datos exactos del aviso para la app, solo lo que la cuenta ya lee en el texto: precio_por_hectarea y hectareas (decimales como texto), proveedor (nombre visible), cultivo, en `reclamo_respondido` reclamo_id (el reclamo de la solicitud de `recurso_id`) y, en `solicitud_republicada`, solicitud_republicada_en (el id de la solicitud nueva). Cada clave aparece solo si el aviso la trae; nulo en los avisos que no hablan de una oferta y en los entregados antes de este campo.', type: 'object', nullable: true, example: ['precio_por_hectarea' => '117.0000', 'proveedor' => 'Mamani Agroservicios', 'hectareas' => '100.0000', 'cultivo' => 'Maíz']),
                                    new OA\Property(property: 'estado_solicitud', description: 'Estado ACTUAL de la solicitud cuando el aviso es de una solicitud; nulo en los demás recursos.', type: 'string', nullable: true, example: 'adjudicada'),
                                    new OA\Property(property: 'rescindida', description: 'Verdadero si la solicitud terminó por rescisión; nulo si el aviso no es de una solicitud.', type: 'boolean', nullable: true, example: false),
                                ],
                                type: 'object',
                            ),
                        ),
                        new OA\Property(property: 'no_leidas', type: 'integer', example: 3),
                        new OA\Property(property: 'siguiente_cursor', description: 'Solo cuando la petición trae `cursor` o `limite`: cursor de la página siguiente o nulo si ya no hay más.', type: 'string', nullable: true),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
        ],
    )]
    public function index(Request $request, LecturaContextoSolicitudes $solicitudes): JsonResponse
    {
        $usuarioId = (int) Auth::guard('sanctum')->id();
        $paginada = PaginaPorCursor::pedida($request->query());
        $siguiente = null;

        if ($paginada) {
            $datos = $request->validate(PaginaPorCursor::reglas());
            $pagina = PaginaPorCursor::deConsulta(Notificacion::query()->deUsuario($usuarioId), 'created_at', true, PaginaPorCursor::limite($datos), $datos['cursor'] ?? null);
            $filas = collect($pagina['filas']);
            $siguiente = $pagina['siguiente_cursor'];
        } else {
            $filas = Notificacion::query()
                ->deUsuario($usuarioId)
                ->orderByRaw('CASE WHEN leida_en IS NULL THEN 0 ELSE 1 END')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::LIMITE)
                ->get();
        }

        // Una sola lectura por página para el estado actual de las solicitudes (sin una consulta por aviso).
        $idsSolicitud = $filas
            ->filter(static fn (Notificacion $aviso): bool => $aviso->recurso_tipo === RecursoNotificable::Solicitud)
            ->map(static fn (Notificacion $aviso): int => (int) $aviso->recurso_id)
            ->unique()
            ->values()
            ->all();
        $contexto = $idsSolicitud === [] ? [] : $solicitudes->porIds($idsSolicitud);

        $avisos = $filas->map(static fn (Notificacion $aviso): array => [
            'id' => $aviso->id,
            'tipo' => $aviso->tipo->value,
            'titulo' => TextoDeAviso::de($aviso->tipo, $aviso->parametros),
            'datos' => TextoDeAviso::datos($aviso->parametros),
            'recurso_tipo' => $aviso->recurso_tipo->value,
            'recurso_id' => $aviso->recurso_id,
            'leida' => $aviso->leida_en !== null,
            'creada_en' => $aviso->created_at?->toIso8601String(),
            'estado_solicitud' => $aviso->recurso_tipo === RecursoNotificable::Solicitud ? ($contexto[$aviso->recurso_id]->estado ?? null) : null,
            'rescindida' => $aviso->recurso_tipo === RecursoNotificable::Solicitud && isset($contexto[$aviso->recurso_id]) ? $contexto[$aviso->recurso_id]->rescindida : null,
        ]);

        return response()->json([
            'data' => $avisos->all(),
            'no_leidas' => Notificacion::query()->deUsuario($usuarioId)->sinLeer()->count(),
            ...($paginada ? ['siguiente_cursor' => $siguiente] : []),
        ]);
    }

    #[OA\Post(
        path: '/api/notificaciones/{id}/leida',
        operationId: 'marcarNotificacionLeida',
        description: 'Marca como leído un aviso de la cuenta. Es idempotente: marcar un aviso ya leído no cambia nada. Un aviso de otra cuenta responde 404.',
        summary: 'Marca un aviso como leído',
        security: [['tokenDispositivo' => []]],
        tags: ['Notificaciones'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 204, description: 'Aviso leído.'),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 404, description: 'El aviso no existe o no es de esta cuenta.'),
        ],
    )]
    public function leer(Request $request, int $id): JsonResponse
    {
        $aviso = Notificacion::query()
            ->deUsuario((int) Auth::guard('sanctum')->id())
            ->whereKey($id)
            ->first();

        abort_if($aviso === null, 404, __('notificaciones.errores.no_encontrada'));

        if ($aviso->leida_en === null) {
            // Fila por fila con `save()`, no `update()` masivo: cada cambio deja su fila de bitácora.
            $aviso->leida_en = now()->toImmutable();
            $aviso->save();
        }

        return response()->json(status: 204);
    }

    #[OA\Post(
        path: '/api/notificaciones/leidas',
        operationId: 'marcarNotificacionesLeidas',
        description: 'Marca como leídos, en una sola operación, todos los avisos sin leer de la cuenta con sesión (nunca los de otra). '
            .'`canal` (opcional: `nuevas_solicitudes`, `ofertas`, `mensajes` o `cuenta`) limita a los avisos de ese canal. '
            .'Es idempotente: una segunda llamada responde `marcadas: 0`. `sin_leer` es el contador que queda, el mismo de `no_leidas` en la lista.',
        summary: 'Marca todos los avisos como leídos',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [new OA\Property(property: 'canal', type: 'string', enum: ['nuevas_solicitudes', 'ofertas', 'mensajes', 'cuenta'], nullable: true)],
                type: 'object',
            ),
        ),
        tags: ['Notificaciones'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Avisos marcados.',
                content: new OA\JsonContent(
                    required: ['marcadas', 'sin_leer'],
                    properties: [
                        new OA\Property(property: 'marcadas', type: 'integer', example: 3),
                        new OA\Property(property: 'sin_leer', type: 'integer', example: 0),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 422, description: 'Canal inválido.'),
        ],
    )]
    public function leerTodas(Request $request, MarcarTodasLeidas $marcar): JsonResponse
    {
        $datos = $request->validate([
            'canal' => ['nullable', 'string', Rule::enum(CanalPush::class)],
        ]);
        $usuarioId = (int) Auth::guard('sanctum')->id();

        $marcadas = $marcar->ejecutar($usuarioId, isset($datos['canal']) ? CanalPush::from($datos['canal']) : null);

        return response()->json([
            'marcadas' => $marcadas,
            'sin_leer' => Notificacion::query()->deUsuario($usuarioId)->sinLeer()->count(),
        ]);
    }
}
