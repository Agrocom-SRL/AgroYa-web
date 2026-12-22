<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Proveedores\Aplicacion\AlcanceDelSolicitante;
use App\Dominios\Proveedores\Aplicacion\CambiarDisponibilidad;
use App\Dominios\Proveedores\Aplicacion\ReenviarARevision;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\CambiarDisponibilidadRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\OperadorResource;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/** Operadores del proveedor del token: el alcance sale del titular autenticado (invariante 5). */
final class OperadoresController
{
    use Autorizado;

    private const PERMISO = 'proveedores.cuenta.gestionar';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly AlcanceDelSolicitante $alcance,
        private readonly LecturaCuentas $cuentas,
        private readonly ReenviarARevision $reenviar,
        private readonly CambiarDisponibilidad $disponibilidad,
    ) {}

    #[OA\Get(
        path: '/api/proveedores/operadores',
        operationId: 'listarOperadores',
        description: 'Operadores del proveedor del que la cuenta es titular, con su estado de aprobación. Nunca lista los de otro proveedor.',
        summary: 'Operadores de mi proveedor',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        responses: [
            new OA\Response(response: 200, description: 'Operadores del proveedor.', content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Operador'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        $proveedor = $this->alcance->proveedorDelTitular($this->usuarioId($request));

        $operadores = $proveedor === null
            ? collect()
            : Operador::query()->where('proveedor_id', $proveedor->id)->orderBy('id')->get();

        $nombres = array_map(static fn ($cuenta): string => $cuenta->nombre, $this->cuentas->porIds($operadores->pluck('usuario_id')->all()));

        return response()->json([
            'data' => $operadores->map(fn (Operador $operador): array => OperadorResource::conNombres($operador, $nombres))->all(),
        ]);
    }

    #[OA\Post(
        path: '/api/proveedores/operadores',
        operationId: 'registrarOperador',
        description: 'Ruta retirada (ADR 0101, decisión del dueño del 2026-12-21): el operador es siempre la unidad y ya no nacen '
            .'empresas (`tercero`) con varios operadores — el titular de un proveedor `tercero` ya no suma operadores desde la app. '
            .'Responde siempre `410` con `codigo: ruta_retirada`, sin crear nada; una app vieja que todavía la llame ve el aviso en '
            .'vez de un `404` sin explicación.',
        summary: 'Ruta retirada: ya no se registran operadores desde la app',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        responses: [
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 410, description: 'Ruta retirada: `codigo: ruta_retirada`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function store(): JsonResponse
    {
        return response()->json([
            'message' => __('proveedores.errores.ruta_retirada'),
            'codigo' => 'ruta_retirada',
        ], 410);
    }

    #[OA\Post(
        path: '/api/proveedores/operadores/{id}/reenviar',
        operationId: 'reenviarOperador',
        description: 'Un operador rechazado, corregido, vuelve a la cola de revisión (`rechazado` → `pendiente`). Lo puede reenviar '
            .'el titular de su proveedor o el propio operador. Idempotente: si el operador ya está `pendiente` porque el último '
            .'documento obligatorio lo reenvió solo (ADR 0100, punto D.14), responde el mismo éxito sin repetir la transición. '
            .'Solo rechaza si el estado no admite reenviar (aprobado, suspendido o baja).',
        summary: 'Reenvía un operador rechazado a revisión',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 204, description: 'Operador `pendiente` (recién reenviado o ya lo estaba).'),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 404, description: 'El operador no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'El operador no está rechazado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function reenviar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        try {
            $this->reenviar->ejecutar($this->usuarioId($request), TipoSujeto::Operador, $id);
        } catch (RegistroInvalido|TransicionDeAprobacionInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(status: 204);
    }

    #[OA\Put(
        path: '/api/proveedores/operadores/{id}/disponibilidad',
        operationId: 'cambiarDisponibilidadDeOperador',
        description: 'El encargado (titular del proveedor) marca a un operador suyo como `disponible`, `ocupado` o `en_trabajo`. '
            .'Solo silencia o reactiva los avisos de ese operador. Gana el último cambio entre el encargado y el operador; la respuesta '
            .'dice quién lo cambió y la app del operador lo muestra («Tu empresa te marcó como ocupado»). El operador de otro proveedor es 404.',
        summary: 'Cambia la disponibilidad de un operador de mi proveedor',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['disponibilidad'], properties: [new OA\Property(property: 'disponibilidad', type: 'string', enum: ['disponible', 'ocupado', 'en_trabajo'], example: 'ocupado')], type: 'object')),
        tags: ['Proveedores'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El operador con su interruptor tras el cambio.', content: new OA\JsonContent(required: ['operador'], properties: [new OA\Property(property: 'operador', ref: '#/components/schemas/Operador')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 404, description: 'El operador no existe o no es de este proveedor.'),
            new OA\Response(response: 422, description: 'Valor de disponibilidad inválido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function cambiarDisponibilidad(CambiarDisponibilidadRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        try {
            $operador = $this->disponibilidad->deUnOperador($this->usuarioId($request), $id, Disponibilidad::from((string) $request->validated('disponibilidad')));
        } catch (RegistroInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        $nombres = array_map(static fn ($cuenta): string => $cuenta->nombre, $this->cuentas->porIds([$operador->usuario_id]));

        return response()->json(['operador' => OperadorResource::conNombres($operador, $nombres)]);
    }
}
