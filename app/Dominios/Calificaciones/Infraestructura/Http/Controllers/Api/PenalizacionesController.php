<?php

namespace App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Api;

use App\Dominios\Calificaciones\Aplicacion\RegistrarEvidenciaDeRescision;
use App\Dominios\Calificaciones\Aplicacion\ResolverRestriccion;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Infraestructura\Http\RespuestaDeCalificacion;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Lo que la persona penalizada hace sobre su propio registro (ADR 0057): subir evidencia de una rescisión por fuerza mayor o
 * por incumplimiento de la contraparte, y apelar una restricción confirmada. Sirve al cliente y al proveedor. Un id ajeno es 404
 * (invariante 5). Las decisiones (exonerar, confirmar, suspender) son del administrador en el panel.
 */
#[OA\Schema(
    schema: 'Cumplimiento',
    title: 'Cumplimiento',
    description: 'Trabajos terminados sobre los últimos 20 trabajos cerrados (ADR 0057). Se muestra desde 5 trabajos; antes `porcentaje` es nulo y `nivel` es `nuevo`. `bajo` es la insignia de cumplimiento bajo (3 o más puntos de reincidencia en 90 días).',
    required: ['porcentaje', 'trabajos', 'nivel'],
    properties: [
        new OA\Property(property: 'porcentaje', type: 'string', nullable: true, example: '92.50'),
        new OA\Property(property: 'trabajos', description: 'Cuántos trabajos cerrados entran en el cálculo (hasta 20).', type: 'integer', example: 12),
        new OA\Property(property: 'nivel', type: 'string', enum: ['nuevo', 'normal', 'bajo'], example: 'normal'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'RestriccionDeCuenta',
    title: 'Restricción de la cuenta',
    description: 'Una restricción que un administrador confirmó tras rescisiones repetidas (ADR 0057). Con una `suspension` el cliente no publica ni acepta y el proveedor no oferta ni acepta (403 `cuenta_restringida`); los trabajos ya adjudicados siguen.',
    required: ['restriccion_id', 'nivel', 'desde', 'hasta', 'motivo'],
    properties: [
        new OA\Property(property: 'restriccion_id', type: 'integer', example: 3),
        new OA\Property(property: 'nivel', type: 'string', enum: ['suspension', 'revision'], example: 'suspension'),
        new OA\Property(property: 'desde', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'hasta', description: 'Nulo en una revisión, que rige hasta que un administrador la levante.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'motivo', type: 'string'),
    ],
    type: 'object',
)]
final class PenalizacionesController
{
    private const PERMISO_CLIENTE = 'solicitudes.solicitud.gestionar';

    private const PERMISO_PROVEEDOR = 'negociacion.oferta.proveedor';

    public function __construct(
        private readonly RegistrarEvidenciaDeRescision $evidencia,
        private readonly ResolverRestriccion $restricciones,
        private readonly IdentidadOperarioToken $identidad,
    ) {}

    #[OA\Post(
        path: '/api/solicitudes/{id}/rescision/evidencias',
        operationId: 'subirEvidenciaDeRescision',
        description: '`id` es el de la solicitud rescindida. Quien rescindió por `fuerza_mayor` o `incumplimiento_contraparte` sube evidencia (texto de 10 a 2000 caracteres) dentro de las 72 h desde la rescisión (ADR 0057, punto 5). Solo quien rescindió, solo en su penalización provisional y sin resolver. La evidencia la ve solo el administrador, que exonera o confirma la penalización; si prueba el incumplimiento de la contraparte, la penalización pasa a ella.',
        summary: 'Subir evidencia de una rescisión',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['texto'], properties: [new OA\Property(property: 'texto', type: 'string', minLength: 10, maxLength: 2000, example: 'Llovió tres días seguidos y el lote quedó anegado; adjunto lo que vimos.')], type: 'object')),
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Evidencia registrada.', content: new OA\JsonContent(required: ['evidencia'], properties: [new OA\Property(property: 'evidencia', required: ['id'], properties: [new OA\Property(property: 'id', type: 'integer')], type: 'object')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe, o la cuenta no fue quien rescindió.'),
            new OA\Response(response: 409, description: 'La penalización ya no está pendiente o pasó el plazo de 72 h.'),
            new OA\Response(response: 422, description: 'El texto no tiene entre 10 y 2000 caracteres.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function evidencia(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);
        $datos = $request->validate(['texto' => ['required', 'string', 'min:'.RegistrarEvidenciaDeRescision::TEXTO_MIN, 'max:'.RegistrarEvidenciaDeRescision::TEXTO_MAX]]);

        try {
            $evidencia = $this->evidencia->ejecutar($this->usuarioId(), $id, $datos['texto']);
        } catch (CalificacionInvalida $excepcion) {
            return RespuestaDeCalificacion::de($excepcion);
        }

        return response()->json(['evidencia' => ['id' => $evidencia->id]], 201);
    }

    #[OA\Post(
        path: '/api/restricciones/{id}/apelar',
        operationId: 'apelarRestriccion',
        description: 'La cuenta restringida apela su restricción (ADR 0057, punto 7), una vez y dentro de los 7 días desde que se confirmó, con un texto de 10 a 2000 caracteres. Un administrador la revisa y puede levantarla.',
        summary: 'Apelar una restricción',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['texto'], properties: [new OA\Property(property: 'texto', type: 'string', minLength: 10, maxLength: 2000)], type: 'object')),
        tags: ['Trabajo'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, description: 'El `restriccion_id` de `restriccion`.', schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Apelación registrada.', content: new OA\JsonContent(required: ['apelacion'], properties: [new OA\Property(property: 'apelacion', required: ['id'], properties: [new OA\Property(property: 'id', type: 'integer')], type: 'object')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de cliente ni de proveedor.'),
            new OA\Response(response: 404, description: 'No existe o no es de tu cuenta.'),
            new OA\Response(response: 409, description: 'Ya apelaste, pasó el plazo o la restricción no está confirmada.'),
            new OA\Response(response: 422, description: 'El texto no tiene entre 10 y 2000 caracteres.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function apelar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);
        $datos = $request->validate(['texto' => ['required', 'string', 'min:10', 'max:2000']]);

        try {
            $apelacion = $this->restricciones->apelar($this->usuarioId(), $id, $datos['texto']);
        } catch (CalificacionInvalida $excepcion) {
            return RespuestaDeCalificacion::de($excepcion);
        }

        return response()->json(['apelacion' => ['id' => $apelacion->id]], 201);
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
