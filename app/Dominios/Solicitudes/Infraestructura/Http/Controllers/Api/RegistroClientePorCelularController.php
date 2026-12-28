<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\RegistroPorCelular;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Solicitudes\Aplicacion\RegistrarClientePorCelular;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClientePorCelularRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Resources\ClienteResource;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Registro público del cliente por celular, sin usuario ni contraseña (ADR 0086). Adaptador delgado: la regla vive en
 * {@see RegistrarClientePorCelular}. Con el interruptor del acceso apagado responde `503 canal_no_disponible`.
 */
final class RegistroClientePorCelularController
{
    /** Lo que la persona completa con la sesión abierta: el documento (el correo ya llega verificado por el token, ADR 0089). */
    private const FALTA = ['documento'];

    #[OA\Post(
        path: '/api/clientes/registro-por-celular',
        operationId: 'registrarClientePorCelular',
        description: 'Crea la cuenta de cliente con el correo ya verificado, sin usuario ni contraseña (ADR 0087 y 0089: el SMS se retiró). '
            .'El correo verificado sale del `token_de_verificacion` (app `cliente`, un solo uso): en la misma transacción se gasta el token, '
            .'se crea la cuenta con ese correo verificado y el `telefono` (obligatorio) como dato de contacto sin verificar, se guardan las aceptaciones y se emite el token de dispositivo. '
            .'Un registro que falla no gasta el token. La cuenta nace `pendiente` de aprobación; `falta` lista lo que la persona '
            .'completa con la sesión abierta. Con el acceso apagado responde `503 canal_no_disponible`. '
            .'Es el único registro público de clientes: el registro con usuario y contraseña se retiró (ADR 0086, etapa 3).',
        summary: 'Registro del cliente por celular verificado',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token_de_verificacion', 'telefono', 'nombre', 'apellido', 'documento_identidad', 'mayor_de_edad', 'acepta_terminos_version', 'acepta_privacidad_version', 'uuid_dispositivo'],
                properties: [
                    new OA\Property(property: 'token_de_verificacion', description: 'Token que entregó `POST /api/verificacion-celular/confirmar` con `app: cliente`. Solo de correo: un token de celular (SMS retirado) responde `422 token_de_verificacion_invalido`.', type: 'string'),
                    new OA\Property(property: 'telefono', description: 'Celular obligatorio (E.164 o celular de Bolivia), dato de contacto sin verificar. Único por tipo de cuenta: si ya está registrado responde `409`.', type: 'string', maxLength: 30, example: '+59171234567'),
                    new OA\Property(property: 'correo', description: 'Se ignora: el correo de la cuenta es el del token.', type: 'string', format: 'email', maxLength: 255, nullable: true, example: 'rosa@correo.com'),
                    new OA\Property(property: 'nombre', type: 'string', example: 'Rosa'),
                    new OA\Property(property: 'apellido', type: 'string', example: 'Condori'),
                    new OA\Property(property: 'empresa', description: 'Dato de referencia opcional, sin exigir una organización formal (ADR 0096): no se fusiona con otras. Las apps publicadas antes de este cambio no lo envían.', type: 'string', maxLength: 150, nullable: true, example: 'Agropecuaria Los Andes'),
                    new OA\Property(property: 'documento_identidad', description: 'Cédula de identidad, obligatoria (ADR 0093). `tipo` es opcional y solo puede ser `ci`, el valor por defecto (ADR 0098; `pasaporte` y `licencia_conducir` responden 422); `numero` de 4 a 20 caracteres y, si es `ci`, con la forma `1234567`, complemento y extensión opcionales (`1234567-1A LP`). Errores `422` en `documento_identidad`, `documento_identidad.tipo` o `documento_identidad.numero`. Si ese documento ya tiene una cuenta de este tipo responde `409 cuenta_ya_registrada`; si es de una persona con cuenta del otro tipo, la cuenta nueva se enlaza a ella (ADR 0046).', properties: [
                        new OA\Property(property: 'tipo', type: 'string', description: 'Solo `ci` (ADR 0098); `pasaporte` y `licencia_conducir` responden 422.', enum: ['ci'], nullable: true, example: 'ci'),
                        new OA\Property(property: 'numero', type: 'string', maxLength: 20, minLength: 4, example: '7654321 LP'),
                    ], type: 'object'),
                    new OA\Property(property: 'mayor_de_edad', description: 'Declaración «Soy mayor de 18 años»: debe ser `true`.', type: 'boolean', example: true),
                    new OA\Property(property: 'acepta_terminos_version', description: 'Versión de los términos que la app mostró (`GET /api/legal/vigentes`) y la persona aceptó. Se guarda con la fecha; si no llega, se anota la vigente. Nunca rechaza el registro (ADR 0108).', type: 'string', example: '2026-2'),
                    new OA\Property(property: 'acepta_privacidad_version', description: 'Versión de la privacidad que la app mostró y la persona aceptó; igual que la de los términos.', type: 'string', example: '2026-2'),
                    new OA\Property(property: 'uuid_dispositivo', description: 'UUID del dispositivo, el mismo que usará `POST /api/auth/token`.', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'nombre_dispositivo', type: 'string', nullable: true, example: 'Moto G84'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Clientes'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Cuenta creada y sesión abierta: lo mismo que `POST /api/auth/token` más `cliente` y `falta`.',
                content: new OA\JsonContent(
                    required: ['token', 'token_type', 'usuario', 'rol', 'dispositivo', 'cliente', 'falta'],
                    properties: [
                        new OA\Property(property: 'token', description: 'Credencial del dispositivo, solo en esta respuesta.', type: 'string', example: '12|aB3cD4...'),
                        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                        new OA\Property(property: 'usuario', ref: '#/components/schemas/UsuarioCampo'),
                        new OA\Property(property: 'rol', ref: '#/components/schemas/RolActivo'),
                        new OA\Property(property: 'dispositivo', ref: '#/components/schemas/Dispositivo'),
                        new OA\Property(property: 'eliminacion', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/Eliminacion')]),
                        new OA\Property(property: 'legal_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/LegalPendiente')]),
                        new OA\Property(property: 'cliente', ref: '#/components/schemas/Cliente'),
                        new OA\Property(property: 'falta', description: 'Lo que la persona completa con la sesión abierta: `documento`.', type: 'array', items: new OA\Items(type: 'string'), example: ['documento']),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 409, description: 'El celular o el correo ya tiene una cuenta de cliente (también el contacto opcional sin verificar): `codigo: cuenta_ya_registrada`, sin decir cuál chocó. No gasta el token; la persona inicia sesión.', content: new OA\JsonContent(ref: '#/components/schemas/CuentaYaRegistrada')),
            new OA\Response(response: 422, description: 'Datos inválidos; `codigo: token_de_verificacion_invalido` (token inexistente, vencido, usado, de otra app o de celular: la app vuelve a verificar el correo). `version_legal_desactualizada` ya no se responde aquí (ADR 0108); el esquema se conserva por las apps instaladas.', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: '#/components/schemas/ErrorValidacion'), new OA\Schema(ref: '#/components/schemas/VersionLegalDesactualizada'), new OA\Schema(ref: '#/components/schemas/ErrorDeCodigo')])),
            new OA\Response(response: 429, description: 'Demasiados registros desde la misma IP; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el acceso está apagado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function store(RegistrarClientePorCelularRequest $request, RegistroPorCelular $celular, RegistrarClientePorCelular $registrar): JsonResponse
    {
        if (! $celular->activo()) {
            return response()->json([
                'message' => __('seguridad.codigos.canal_no_disponible'),
                'codigo' => 'canal_no_disponible',
                'canal' => CanalDeCodigo::Correo->value,
            ], 503);
        }

        try {
            $resultado = $registrar->ejecutar($request->validated());
        } catch (CuentaYaRegistrada $excepcion) {
            return response()->json($excepcion->cuerpo(), 409);
        } catch (TokenDeVerificacionInvalido $excepcion) {
            return response()->json($excepcion->cuerpo(), 422);
        }

        return response()->json([
            ...$resultado['sesion'],
            'cliente' => (new ClienteResource($resultado['cliente']))->resolve($request),
            'falta' => self::FALTA,
        ], 201);
    }
}
