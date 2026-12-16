<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Calificaciones\Contratos\CumplimientoDeLasPartes;
use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Negociacion\Aplicacion\CancelarComoProveedor;
use App\Dominios\Negociacion\Aplicacion\ReputacionDelProveedor;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Http\RespuestaDeNegociacion;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Lo que el proveedor consulta o intenta sobre un servicio adjudicado: la cancelación que ya no existe
 * (ahora se rescinde, ADR 0052) y su reputación.
 */
#[OA\Tag(name: 'Proveedor', description: 'Reputación del proveedor y la cancelación de un servicio adjudicado, que ahora se rescinde (ADR 0052).')]
final class ProveedorController
{
    use ActuaDeLaCuenta;

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly CancelarComoProveedor $cancelarComoProveedor,
        private readonly ReputacionDelProveedor $reputacion,
        private readonly CumplimientoDeLasPartes $cumplimiento,
        private readonly RestriccionesDeCuenta $restricciones,
    ) {}

    #[OA\Post(
        path: '/api/solicitudes/{id}/cancelar-proveedor',
        operationId: 'cancelarComoProveedor',
        description: 'Con la solicitud `adjudicada` o `en_ejecucion` ya no devuelve la solicitud al mercado: responde 409 con `codigo: usar_rescindir` y el proveedor usa `POST /api/solicitudes/{id}/rescindir` («Rescindir trabajo»), que penaliza. Antes de adjudicar el proveedor retira su oferta con `POST /api/ofertas/{id}/retirar`.',
        summary: 'Cancelar un servicio adjudicado (proveedor)',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['motivo'], properties: [new OA\Property(property: 'motivo', type: 'string', example: 'El dron quedó en mantenimiento.')], type: 'object')),
        tags: ['Proveedor'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor.'),
            new OA\Response(response: 404, description: 'La solicitud no es del proveedor de la cuenta.'),
            new OA\Response(response: 409, description: 'La solicitud está adjudicada o en ejecución (`usar_rescindir`: se rescinde) o ya no está en un estado que lo admita (`estado_invalido`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorConflicto')),
            new OA\Response(response: 422, description: 'Falta el motivo.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function cancelarProveedor(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.oferta.proveedor');

        try {
            $this->cancelarComoProveedor->ejecutar($this->usuarioId(), $id, (string) $request->input('motivo', ''));
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(null, 204);
    }

    #[OA\Get(
        path: '/api/reputacion',
        operationId: 'verReputacion',
        description: 'La reputación del proveedor de la cuenta: calificación, tasa de cancelación (obsoleta desde el ADR 0058: usa `cumplimiento`), cumplimiento, puntos de reincidencia de tu cuenta y la restricción que un administrador confirmó, si la hay. Sin tasa de aceptación: si una cifra pasa el umbral se alerta al panel y decide el administrador. `rescisiones` cuenta los servicios adjudicados o en ejecución que rescindiste (ADR 0052); cada una ya suma una calificación de 1 estrella a `calificacion_promedio`.',
        summary: 'Mi reputación',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedor'],
        responses: [
            new OA\Response(response: 200, description: 'La reputación.', content: new OA\JsonContent(required: ['reputacion'], properties: [new OA\Property(
                property: 'reputacion',
                required: ['calificacion_promedio', 'calificaciones_conteo', 'tasa_cancelacion', 'adjudicadas', 'canceladas', 'alerta_cancelacion', 'rescisiones', 'cumplimiento', 'puntos_90d', 'nivel_reincidencia', 'restriccion'],
                properties: [
                    new OA\Property(property: 'calificacion_promedio', description: 'Promedio ponderado; cada rescisión suma una calificación de 1 estrella.', type: 'string', example: '4.50'),
                    new OA\Property(property: 'calificaciones_conteo', type: 'integer', example: 12),
                    new OA\Property(property: 'tasa_cancelacion', type: 'string', example: '0.0500'),
                    new OA\Property(property: 'adjudicadas', type: 'integer', example: 20),
                    new OA\Property(property: 'canceladas', description: 'Servicios de los que saliste tras adjudicar en la ventana (cancelaciones y rescisiones, sin duplicar); es el numerador de `tasa_cancelacion`.', type: 'integer', example: 1),
                    new OA\Property(property: 'alerta_cancelacion', type: 'boolean', example: false),
                    new OA\Property(property: 'rescisiones', description: 'Servicios adjudicados o en ejecución que rescindiste (ADR 0052), sin contar las exoneradas. Cada una suma tantas calificaciones de 1 estrella como el peso de su tramo (ADR 0058).', type: 'integer', example: 0),
                    new OA\Property(property: 'cumplimiento', ref: '#/components/schemas/Cumplimiento'),
                    new OA\Property(property: 'puntos_90d', description: 'Los puntos de reincidencia firmes de tu cuenta en los últimos 90 días (ADR 0058).', type: 'integer', example: 0),
                    new OA\Property(property: 'nivel_reincidencia', type: 'string', enum: ['ninguno', 'aviso', 'prioridad_baja', 'suspension_propuesta', 'revision'], example: 'ninguno'),
                    new OA\Property(property: 'restriccion', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/RestriccionDeCuenta')]),
                ],
                type: 'object',
            )], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no es de proveedor.'),
            new OA\Response(response: 404, description: 'La cuenta no pertenece a ningún proveedor.'),
        ],
    )]
    public function reputacion(Request $request): JsonResponse
    {
        $this->exigirPermiso($request, 'negociacion.oferta.proveedor');

        try {
            $r = $this->reputacion->deLaCuenta($this->usuarioId());
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        $propia = $this->restricciones->resumenDeLaCuenta($this->usuarioId());

        return response()->json(['reputacion' => [
            'calificacion_promedio' => $r['proveedor']->calificacionPromedio,
            'calificaciones_conteo' => $r['proveedor']->calificacionesConteo,
            'tasa_cancelacion' => $r['tasa_cancelacion'],
            'adjudicadas' => $r['adjudicadas'],
            'canceladas' => $r['canceladas'],
            'alerta_cancelacion' => $r['alerta_cancelacion'],
            'rescisiones' => $r['rescisiones'],
            'cumplimiento' => $this->cumplimiento->deProveedor($r['proveedor']->id, $this->usuarioId()),
            'puntos_90d' => $propia['puntos_90d'],
            'nivel_reincidencia' => $propia['nivel'],
            'restriccion' => $propia['restriccion'],
        ]]);
    }
}
