<?php

namespace App\Dominios\Flota\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Flota\Aplicacion\ActualizarDron;
use App\Dominios\Flota\Aplicacion\DronPrincipal;
use App\Dominios\Flota\Aplicacion\ReenviarDron;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Dominio\Excepciones\DronPrincipalInvalido;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Flota\Infraestructura\Http\Requests\GuardarDronRequest;
use App\Dominios\Flota\Infraestructura\Http\Resources\DronResource;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Drones del proveedor del token (ADR 0029). Cada operación parte del titular
 * autenticado: un dron de otro proveedor es 404 aunque se adivine el id
 * (invariante 5). El dron no lleva documentos (ADR 0053): solo fotos.
 */
final class DronesController
{
    private const PERMISO = 'proveedores.cuenta.gestionar';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaEquipos $equipos,
        private readonly RegistrarDron $registrar,
        private readonly ActualizarDron $actualizar,
        private readonly ReenviarDron $reenviar,
        private readonly DronPrincipal $principal,
    ) {}

    #[OA\Get(
        path: '/api/proveedores/drones',
        operationId: 'listarDrones',
        description: 'Drones que el proveedor del que la cuenta es titular opera, con su estado de aprobación y sus ciclos de batería. '
            .'El operador de un proveedor recibe, en solo lectura, los drones de sus equipos vigentes.',
        summary: 'Drones de mi proveedor',
        security: [['tokenDispositivo' => []]],
        tags: ['Flota'],
        responses: [
            new OA\Response(response: 200, description: 'Drones.', content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Dron'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona ni ve drones.'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        if (! $this->identidad->tienePermiso($request, self::PERMISO)) {
            return $this->deMisEquipos($request);
        }

        $proveedor = $this->proveedores->proveedorDelTitular($this->usuarioId($request));

        $drones = $proveedor === null
            ? collect()
            : Dron::query()->where('operador_proveedor_id', $proveedor->id)->orderBy('id')->get();
        $principal = $proveedor === null ? null : $this->principal->delTitular($proveedor->id);

        return response()->json(['data' => $this->lista($request, $drones, $principal === null ? [] : [$principal])]);
    }

    #[OA\Post(
        path: '/api/proveedores/drones',
        operationId: 'registrarDron',
        description: 'El titular registra un dron suyo. Queda `pendiente` hasta que un administrador lo aprueba con sus '
            .'fotos. La capacidad va como string decimal.',
        summary: 'Registra un dron',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['marca', 'modelo', 'capacidad_tanque_l'],
                properties: [
                    new OA\Property(property: 'marca', type: 'string', example: 'DJI'),
                    new OA\Property(property: 'modelo', type: 'string', example: 'Agras T40'),
                    new OA\Property(property: 'capacidad_tanque_l', type: 'string', example: '40.00'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Flota'],
        responses: [
            new OA\Response(response: 201, description: 'Dron creado `pendiente`.', content: new OA\JsonContent(required: ['dron'], properties: [new OA\Property(property: 'dron', ref: '#/components/schemas/Dron')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 422, description: 'Datos inválidos o el proveedor no admite altas.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(GuardarDronRequest $request): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $dron = $this->registrar->ejecutar($this->usuarioId($request), $request->validated());
        } catch (OperacionDeFlotaInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['dron' => (new DronResource($dron))->resolve($request)], 201);
    }

    #[OA\Put(
        path: '/api/proveedores/drones/{id}',
        operationId: 'actualizarDron',
        description: 'Corrige la ficha de un dron suyo mientras espera revisión o tras un rechazo. Un dron aprobado no se edita: '
            .'cambiar su marca, modelo o capacidad invalidaría lo que el administrador revisó.',
        summary: 'Corrige un dron pendiente o rechazado',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['marca', 'modelo', 'capacidad_tanque_l'],
                properties: [
                    new OA\Property(property: 'marca', type: 'string'),
                    new OA\Property(property: 'modelo', type: 'string'),
                    new OA\Property(property: 'capacidad_tanque_l', type: 'string', example: '40.00'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Flota'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Dron actualizado.', content: new OA\JsonContent(required: ['dron'], properties: [new OA\Property(property: 'dron', ref: '#/components/schemas/Dron')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 404, description: 'El dron no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'Datos inválidos o el dron ya no se puede editar.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function update(GuardarDronRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $dron = $this->actualizar->ejecutar($this->usuarioId($request), $id, $request->validated());
        } catch (OperacionDeFlotaInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['dron' => (new DronResource($dron))->resolve($request)]);
    }

    #[OA\Put(
        path: '/api/proveedores/drones/{id}/principal',
        operationId: 'marcarDronPrincipal',
        description: 'El titular elige con cuál de sus drones aprobados oferta desde ahora; el anterior deja de ser el principal. '
            .'Idempotente. Las ofertas enviadas y los trabajos en curso conservan el dron con el que nacieron (ADR 0105).',
        summary: 'Marca un dron como principal',
        security: [['tokenDispositivo' => []]],
        tags: ['Flota'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'El dron, ya principal.', content: new OA\JsonContent(required: ['dron'], properties: [new OA\Property(property: 'dron', ref: '#/components/schemas/Dron')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 404, description: 'El dron no existe o no es de esta cuenta.'),
            new OA\Response(
                response: 409,
                description: '`dron_no_aprobado`: está pendiente, rechazado, suspendido o dado de baja. `dron_en_otro_equipo`: lo usa otro operador de la empresa. '
                    .'`operador_no_disponible`: la cuenta está rechazada, suspendida o de baja, o el titular no tiene ficha de operador.',
                content: new OA\JsonContent(required: ['message', 'codigo'], properties: [
                    new OA\Property(property: 'message', type: 'string', example: 'Solo un dron aprobado puede ser el principal.'),
                    new OA\Property(property: 'codigo', type: 'string', enum: ['dron_no_aprobado', 'dron_en_otro_equipo', 'operador_no_disponible'], example: 'dron_no_aprobado'),
                ], type: 'object'),
            ),
            new OA\Response(response: 422, description: 'La cuenta no es titular de un proveedor.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function principal(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $dron = $this->principal->marcar($this->usuarioId($request), $id);
        } catch (OperacionDeFlotaInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        } catch (DronPrincipalInvalido $excepcion) {
            return response()->json(['message' => $excepcion->getMessage(), 'codigo' => $excepcion->codigo], 409);
        }

        return response()->json(['dron' => (new DronResource($dron, true))->resolve($request)]);
    }

    #[OA\Post(
        path: '/api/proveedores/drones/{id}/reenviar',
        operationId: 'reenviarDron',
        description: 'Un dron rechazado, corregido, vuelve a la cola de revisión (`rechazado` → `pendiente`).',
        summary: 'Reenvía un dron rechazado a revisión',
        security: [['tokenDispositivo' => []]],
        tags: ['Flota'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 204, description: 'Dron otra vez `pendiente`.'),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 404, description: 'El dron no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'El dron no está rechazado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function reenviar(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request);

        try {
            $this->reenviar->ejecutar($this->usuarioId($request), $id);
        } catch (OperacionDeFlotaInvalida|TransicionDeAprobacionInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(status: 204);
    }

    private function usuarioId(Request $request): int
    {
        return (int) Auth::guard('sanctum')->id();
    }

    private function exigirPermiso(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO), 403, __('aprobacion.errores.sin_permiso'));
    }

    /** Solo lectura para el operador: los drones de los equipos vigentes en los que la cuenta es operador. */
    private function deMisEquipos(Request $request): JsonResponse
    {
        abort_unless($this->identidad->tienePermiso($request, 'proveedores.cuenta.ver'), 403, __('aprobacion.errores.sin_permiso'));

        $equipos = $this->equipos->equiposDeCuenta($this->usuarioId($request));
        $dronIds = $equipos === [] ? [] : Equipo::query()->whereIn('id', $equipos)->pluck('dron_id')->all();

        $drones = $dronIds === [] ? collect() : Dron::query()->whereIn('id', $dronIds)->orderBy('id')->get();
        $principales = array_map($this->principal->delOperador(...), $this->proveedores->registrosDeCuenta($this->usuarioId($request))['operadores']);

        return response()->json(['data' => $this->lista($request, $drones, array_values(array_filter($principales)))]);
    }

    /**
     * @param  Collection<int, Dron>  $drones
     * @param  list<int>  $principales
     * @return list<array<string, mixed>>
     */
    private function lista(Request $request, Collection $drones, array $principales): array
    {
        return array_values($drones->map(static fn (Dron $dron): array => (new DronResource($dron, in_array($dron->id, $principales, true)))->resolve($request))->all());
    }
}
