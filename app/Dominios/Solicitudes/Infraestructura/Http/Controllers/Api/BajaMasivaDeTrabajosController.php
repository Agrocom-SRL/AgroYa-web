<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Solicitudes\Aplicacion\DarDeBajaTodosMisTrabajos;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\DarDeBajaTodosMisTrabajosRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * «Dar de baja todos mis trabajos», el pendiente de la cuenta de proveedor en la pantalla de bloqueo al eliminar la
 * cuenta (ADR 0047 y 0099 §D). Adaptador delgado: la regla vive en {@see DarDeBajaTodosMisTrabajos}.
 */
final class BajaMasivaDeTrabajosController
{
    public function __construct(private readonly DarDeBajaTodosMisTrabajos $baja) {}

    #[OA\Get(
        path: '/api/cuenta/trabajos-en-curso/baja',
        operationId: 'vistaPreviaDeDarDeBajaTodosMisTrabajos',
        description: 'La consecuencia sumada de «Dar de baja todos mis trabajos», antes de confirmar (ADR 0099 §D): cuántos trabajos adjudicados o en '
            .'ejecución tiene la cuenta de proveedor y la penalización provisional (causa `baja_de_la_cuenta`) que resultaría en cada uno. Solo lee, no '
            .'registra nada. `trabajos: 0` si no hay ninguno.',
        summary: 'Vista previa de dar de baja todos mis trabajos',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'La consecuencia sumada.',
                content: new OA\JsonContent(
                    required: ['trabajos', 'puntos', 'peso', 'detalle'],
                    properties: [
                        new OA\Property(property: 'trabajos', type: 'integer', example: 2),
                        new OA\Property(property: 'puntos', description: 'Puntos de reincidencia que sumaría si quedan firmes (ADR 0058).', type: 'integer', example: 2),
                        new OA\Property(property: 'peso', description: 'Estrellas de 1 que sumarían al promedio si quedan firmes.', type: 'integer', example: 2),
                        new OA\Property(property: 'detalle', type: 'array', items: new OA\Items(type: 'object')),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
        ],
    )]
    public function vistaPrevia(Request $request): JsonResponse
    {
        return response()->json($this->baja->vistaPrevia($this->usuarioId($request)));
    }

    #[OA\Post(
        path: '/api/cuenta/trabajos-en-curso/baja',
        operationId: 'darDeBajaTodosMisTrabajos',
        description: 'Rescinde de una sola vez, con un motivo común, todos los trabajos adjudicados o en ejecución de la cuenta de proveedor (ADR 0047 y '
            .'0099 §D): todo o nada, en una sola transacción. Cada trabajo queda `cancelado` con causa `baja_de_la_cuenta` (penalización provisional: '
            .'firme si la persona conserva la cuenta, se descarta si la eliminación se ejecuta) y avisa a la contraparte; la solicitud del cliente se '
            .'republica sola. Sin trabajos en curso no es un error: `dados_de_baja: []`.',
        summary: 'Dar de baja todos mis trabajos',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['motivo'],
                properties: [new OA\Property(property: 'motivo', description: 'De 10 a 500 caracteres.', type: 'string', example: 'Dejo de operar en la plataforma: elimino mi cuenta.')],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Dados de baja (puede ser una lista vacía).',
                content: new OA\JsonContent(required: ['dados_de_baja'], properties: [new OA\Property(property: 'dados_de_baja', type: 'array', items: new OA\Items(type: 'integer'), example: [101, 102])], type: 'object'),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 422, description: 'Motivo ausente o demasiado corto (menos de 10 caracteres).', content: new OA\JsonContent(required: ['message', 'errors'], properties: [new OA\Property(property: 'message', type: 'string'), new OA\Property(property: 'errors', type: 'object')], type: 'object')),
        ],
    )]
    public function ejecutar(DarDeBajaTodosMisTrabajosRequest $request): JsonResponse
    {
        try {
            $ids = $this->baja->ejecutar($this->usuarioId($request), (string) $request->validated('motivo'));
        } catch (SolicitudInvalida $falla) {
            return RechazoDeDominio::respuesta($falla, 'motivo');
        }

        return response()->json(['dados_de_baja' => $ids]);
    }

    private function usuarioId(Request $request): int
    {
        return (int) Auth::guard('sanctum')->id();
    }
}
