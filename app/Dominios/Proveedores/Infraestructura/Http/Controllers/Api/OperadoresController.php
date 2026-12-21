<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Proveedores\Aplicacion\AlcanceDelSolicitante;
use App\Dominios\Proveedores\Aplicacion\CambiarDisponibilidad;
use App\Dominios\Proveedores\Aplicacion\ReenviarARevision;
use App\Dominios\Proveedores\Aplicacion\RegistrarOperador;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\CambiarDisponibilidadRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarOperadorRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\OperadorResource;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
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
        private readonly RegistrarOperador $registrar,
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
        description: 'El titular de un proveedor `tercero` registra a un operador suyo: crea la cuenta (rol `operador`) y el operador '
            .'queda `pendiente` hasta que un administrador lo aprueba. El proveedor `independiente` es su propio operador y no '
            .'suma otros. La cuenta no lleva usuario ni contraseña: el operador entra a su app con el código que le llega al correo '
            .'(ADR 0089), por eso el `email` es obligatorio (se guarda en minúsculas, único entre las cuentas de proveedor, sin verificar '
            .'hasta su primera entrada; sin él o repetido responde `422` con el error en `email`). El celular también es obligatorio, como contacto. '
            .'Un `username` o `password` enviado se ignora.',
        summary: 'Registra un operador de mi proveedor',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['nombre', 'email', 'telefono', 'mayor_de_edad', 'licencia_numero', 'licencia_vence', 'categoria_habilitacion'],
                properties: [
                    new OA\Property(property: 'nombre', type: 'string', example: 'Marcelo Terrazas'),
                    new OA\Property(property: 'email', description: 'Correo con el que el operador entra a su app (ahí le llega el código). Se guarda en minúsculas y es único entre las cuentas de proveedor.', type: 'string', format: 'email', example: 'marcelo@example.com'),
                    new OA\Property(property: 'licencia_numero', type: 'string', example: 'RPA-2291'),
                    new OA\Property(property: 'mayor_de_edad', description: 'Declaración «Soy mayor de 18 años»: debe ser `true`.', type: 'boolean', example: true),
                    new OA\Property(property: 'telefono', description: 'Celular del operador, dato de contacto sin verificar. Se guarda en E.164 y es único entre las cuentas de proveedor.', type: 'string', example: '+591 70012345'),
                    new OA\Property(property: 'documento_tipo', type: 'string', description: 'Solo `ci` (ADR 0098); `pasaporte` y `licencia_conducir` responden 422.', enum: ['ci'], nullable: true),
                    new OA\Property(property: 'documento_numero', description: 'Documento del operador: con `nombres` y `apellidos`, lo identifica como persona única.', type: 'string', nullable: true),
                    new OA\Property(property: 'nombres', type: 'string', nullable: true),
                    new OA\Property(property: 'apellidos', type: 'string', nullable: true),
                    new OA\Property(property: 'licencia_vence', type: 'string', format: 'date', example: '2027-06-30'),
                    new OA\Property(property: 'categoria_habilitacion', type: 'string', example: 'RPAS agrícola'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Proveedores'],
        responses: [
            new OA\Response(response: 201, description: 'Operador creado `pendiente`.', content: new OA\JsonContent(required: ['operador'], properties: [new OA\Property(property: 'operador', ref: '#/components/schemas/Operador')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no gestiona un proveedor.'),
            new OA\Response(response: 409, description: 'Ese teléfono o esa persona (documento) ya tiene una cuenta de proveedor: `codigo: cuenta_ya_registrada`.', content: new OA\JsonContent(ref: '#/components/schemas/CuentaYaRegistrada')),
            new OA\Response(response: 422, description: 'Datos inválidos (falta el teléfono o no es válido), correo ya registrado, o el proveedor no admite operadores.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function store(RegistrarOperadorRequest $request): JsonResponse
    {
        $this->exigirPermiso($this->identidad, $request, self::PERMISO);

        try {
            $operador = $this->registrar->ejecutar($this->usuarioId($request), $request->validated());
        } catch (CuentaYaRegistrada $excepcion) {
            return response()->json($excepcion->cuerpo(), 409);
        } catch (RegistroInvalido|CuentaDuplicada $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }

        return response()->json(['operador' => OperadorResource::conNombres($operador, [$operador->usuario_id => (string) $request->validated('nombre')])], 201);
    }

    #[OA\Post(
        path: '/api/proveedores/operadores/{id}/reenviar',
        operationId: 'reenviarOperador',
        description: 'Un operador rechazado, corregido, vuelve a la cola de revisión (`rechazado` → `pendiente`). Lo puede reenviar el titular de su proveedor o el propio operador.',
        summary: 'Reenvía un operador rechazado a revisión',
        security: [['tokenDispositivo' => []]],
        tags: ['Proveedores'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 204, description: 'Operador otra vez `pendiente`.'),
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
