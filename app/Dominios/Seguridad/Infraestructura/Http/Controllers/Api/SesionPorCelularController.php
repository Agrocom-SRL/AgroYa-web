<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\AccesoPorCelularActivo;
use App\Dominios\Seguridad\Aplicacion\EliminarMiCuenta;
use App\Dominios\Seguridad\Aplicacion\EntrarPorCelular;
use App\Dominios\Seguridad\Aplicacion\ResultadoEntradaPorCelular;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\EntrarPorCelularRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\DispositivoResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\EliminacionResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\RolActivoResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\UsuarioCampoResource;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Entrada a una cuenta existente solo con el correo verificado (ADR 0089; la ruta conserva su nombre). Adaptador delgado: la
 * regla vive en {@see EntrarPorCelular}. La respuesta 200 tiene la misma forma que `POST /api/auth/token` más `falta`.
 */
final class SesionPorCelularController
{
    #[OA\Post(
        path: '/api/sesion/por-celular',
        operationId: 'entrarPorCelular',
        description: 'Abre la sesión del dispositivo en una cuenta existente con el correo ya verificado con el código, sin usuario '
            .'ni contraseña (ADR 0087 y 0089: el SMS se retiró). El correo sale del `token_de_verificacion` (de `POST /api/verificacion-celular/confirmar`, '
            .'un solo uso, de la misma `app`) y busca la cuenta por su correo; un token de celular responde `422 token_de_verificacion_invalido`. Al abrir la sesión el correo queda verificado (también el que cargó la oficina). Con cuenta del tipo de la app, en la misma transacción se gasta el '
            .'token y se emite el token de dispositivo. Sin cuenta responde `404 sin_cuenta` y NO gasta el token: la app sigue al registro '
            .'con el mismo token. Tampoco lo gastan el `409` ni el `403`. Con el acceso apagado, `503 canal_no_disponible`.',
        summary: 'Entrar con el correo verificado',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token_de_verificacion', 'app', 'uuid_dispositivo'],
                properties: [
                    new OA\Property(property: 'token_de_verificacion', description: 'Token que entregó `POST /api/verificacion-celular/confirmar`.', type: 'string'),
                    new OA\Property(property: 'app', description: 'App con la que se verificó el correo. `operador` se trata como `proveedor`.', type: 'string', enum: ['cliente', 'proveedor', 'operador'], example: 'cliente'),
                    new OA\Property(property: 'uuid_dispositivo', description: 'UUID del dispositivo, el mismo que usa `POST /api/auth/token`.', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'nombre_dispositivo', type: 'string', maxLength: 80, nullable: true, example: 'Moto G84'),
                    new OA\Property(property: 'role_id', description: 'Rol con el que opera el dispositivo; solo si la cuenta tiene más de un rol vivo (ver el `409`).', type: 'integer', nullable: true),
                ],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Sesión abierta: lo mismo que `POST /api/auth/token` más `falta`.',
                content: new OA\JsonContent(
                    required: ['token', 'token_type', 'usuario', 'rol', 'dispositivo', 'falta'],
                    properties: [
                        new OA\Property(property: 'token', description: 'Credencial del dispositivo, solo en esta respuesta.', type: 'string', example: '12|aB3cD4...'),
                        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                        new OA\Property(property: 'usuario', ref: '#/components/schemas/UsuarioCampo'),
                        new OA\Property(property: 'rol', ref: '#/components/schemas/RolActivo'),
                        new OA\Property(property: 'dispositivo', ref: '#/components/schemas/Dispositivo'),
                        new OA\Property(property: 'eliminacion', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/Eliminacion')]),
                        new OA\Property(property: 'legal_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/LegalPendiente')]),
                        new OA\Property(property: 'falta', description: 'Lo que la persona completa con la sesión abierta: `telefono` (cuenta sin celular, dato de contacto sin verificar; ADR 0089) y `correo` (cuenta sin correo).', type: 'array', items: new OA\Items(type: 'string', enum: ['telefono', 'correo']), example: ['correo']),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 403, description: '`cuenta_deshabilitada`: la cuenta existe pero está deshabilitada. No gasta el token.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(response: 404, description: '`sin_cuenta`: el correo no tiene cuenta del tipo de la app. No gasta el token: la app sigue al registro por celular con el mismo.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(
                response: 409,
                description: 'No gasta el token. `codigo: telefono_en_conflicto`: hay más de una cuenta de esa app con ese teléfono (va al informe del panel). Una sola cuenta con el teléfono sin verificar entra y queda verificada. '
                    .'`codigo: rol_dispositivo_requerido`: la cuenta tiene más de un rol vivo; se reintenta con el mismo token y `role_id`.',
                content: new OA\JsonContent(
                    required: ['message', 'codigo'],
                    properties: [
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(property: 'codigo', type: 'string', enum: ['telefono_en_conflicto', 'rol_dispositivo_requerido']),
                        new OA\Property(property: 'roles', type: 'array', items: new OA\Items(ref: '#/components/schemas/RolActivo')),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 422, description: 'Datos inválidos, o `codigo: token_de_verificacion_invalido` (inexistente, vencido, usado, de otra app o de celular: la app vuelve a verificar el correo).', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: '#/components/schemas/ErrorValidacion'), new OA\Schema(ref: '#/components/schemas/ErrorDeCodigo')])),
            new OA\Response(response: 429, description: 'Demasiados intentos desde la misma IP (10 por minuto, 60 por hora); reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el acceso está apagado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function store(EntrarPorCelularRequest $request, AccesoPorCelularActivo $acceso, EntrarPorCelular $entrar, EliminarMiCuenta $eliminacion, AceptacionesLegales $aceptaciones): JsonResponse
    {
        if (! $acceso->activo()) {
            return response()->json([
                'message' => __('seguridad.codigos.canal_no_disponible'),
                'codigo' => 'canal_no_disponible',
                'canal' => CanalDeCodigo::Correo->value,
            ], 503);
        }

        $datos = $request->validated();
        $app = TipoCuenta::dePedidoDeApp((string) $datos['app']) ?? TipoCuenta::Cliente;

        try {
            $resultado = $entrar->ejecutar(
                (string) $datos['token_de_verificacion'],
                $app,
                (string) $datos['uuid_dispositivo'],
                isset($datos['nombre_dispositivo']) ? (string) $datos['nombre_dispositivo'] : null,
                isset($datos['role_id']) ? (int) $datos['role_id'] : null,
            );
        } catch (TokenDeVerificacionInvalido $excepcion) {
            return response()->json($excepcion->cuerpo(), 422);
        }

        return match ($resultado->resultado) {
            ResultadoEntradaPorCelular::SIN_CUENTA => $this->error('sin_cuenta', 404),
            ResultadoEntradaPorCelular::EN_CONFLICTO => $this->error('telefono_en_conflicto', 409),
            ResultadoEntradaPorCelular::DESHABILITADA => $this->error('cuenta_deshabilitada', 403),
            ResultadoEntradaPorCelular::ELEGIR_ROL => response()->json([
                'message' => __('seguridad.respuestas.rol_dispositivo_requerido'),
                'codigo' => 'rol_dispositivo_requerido',
                'roles' => RolActivoResource::collection($resultado->emision->rolesDisponibles ?? collect()),
            ], 409),
            default => $this->sesion($resultado, $eliminacion, $aceptaciones),
        };
    }

    private function sesion(ResultadoEntradaPorCelular $resultado, EliminarMiCuenta $eliminacion, AceptacionesLegales $aceptaciones): JsonResponse
    {
        /** @var SecUser $usuario */
        $usuario = $resultado->usuario;
        /** @var SecTokenDispositivo $token */
        $token = $resultado->emision?->token;

        return response()->json([
            'token' => $resultado->emision?->tokenPlano,
            'token_type' => 'Bearer',
            'usuario' => new UsuarioCampoResource($usuario),
            'rol' => new RolActivoResource($token->rol),
            'dispositivo' => new DispositivoResource($token),
            'eliminacion' => EliminacionResource::de($eliminacion->vigente($usuario)),
            'legal_pendiente' => $aceptaciones->pendientesDe($usuario->id),
            // Lo que Seguridad sabe que falta; el documento de la ficha (cliente o proveedor) queda pendiente.
            'falta' => array_values(array_filter([$usuario->telefono === null ? 'telefono' : null, $usuario->email === null ? 'correo' : null])),
        ]);
    }

    private function error(string $codigo, int $estado): JsonResponse
    {
        return response()->json(['message' => __('seguridad.respuestas.'.$codigo), 'codigo' => $codigo], $estado);
    }
}
