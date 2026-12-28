<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api;

use App\Dominios\Proveedores\Aplicacion\RegistrarProveedorPorCelular;
use App\Dominios\Proveedores\Dominio\SiguientePasoDelRegistro;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorPorCelularRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\ProveedorResource;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\RegistroPorCelular;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Registro público del proveedor por celular, sin usuario ni contraseña (ADR 0086). Adaptador delgado: la regla vive en
 * {@see RegistrarProveedorPorCelular}. Con el interruptor del acceso apagado responde `503 canal_no_disponible`.
 */
final class RegistroProveedorPorCelularController
{
    public function __construct(private readonly VerificacionDocumental $estadoDocumental) {}

    #[OA\Post(
        path: '/api/proveedores/registro-por-celular',
        operationId: 'registrarProveedorPorCelular',
        description: 'Crea la cuenta de proveedor con el correo ya verificado, sin usuario ni contraseña (ADR 0087 y 0089: el SMS se retiró). '
            .'El correo verificado sale del `token_de_verificacion` (app `proveedor`, un solo uso): en la misma transacción se gasta el token, '
            .'se crea la cuenta con ese correo verificado y el `telefono` (obligatorio) como dato de contacto sin verificar, se guardan las aceptaciones y se emite el token de dispositivo. '
            .'Un registro que falla no gasta el token. La cuenta nace `pendiente` de aprobación (rol `proveedor`, más `operador` si es independiente); `siguiente_paso` dice lo que sigue '
            .'con la sesión abierta (documentos, dron). Con el acceso apagado responde `503 canal_no_disponible`. '
            .'Es el único registro público de proveedores: el registro con usuario y contraseña se retiró (ADR 0086, etapa 3).',
        summary: 'Registro del proveedor por celular verificado',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token_de_verificacion', 'telefono', 'nombre', 'apellido', 'documento_identidad', 'mayor_de_edad', 'acepta_terminos_version', 'acepta_privacidad_version', 'uuid_dispositivo'],
                properties: [
                    new OA\Property(property: 'token_de_verificacion', description: 'Token que entregó `POST /api/verificacion-celular/confirmar` con `app: proveedor`. Solo de correo: un token de celular (SMS retirado) responde `422 token_de_verificacion_invalido`.', type: 'string'),
                    new OA\Property(property: 'telefono', description: 'Celular obligatorio (E.164 o celular de Bolivia), dato de contacto sin verificar. Único por tipo de cuenta: si ya está registrado responde `409`.', type: 'string', maxLength: 30, example: '+59171234567'),
                    new OA\Property(property: 'correo', description: 'Se ignora: el correo de la cuenta es el del token.', type: 'string', format: 'email', maxLength: 255, nullable: true, example: 'rosa@correo.com'),
                    new OA\Property(property: 'nombre', type: 'string', example: 'Carlos'),
                    new OA\Property(property: 'apellido', type: 'string', example: 'Mamani'),
                    new OA\Property(property: 'empresa', description: '«Empresa (opcional)»: dato de referencia que declara el titular independiente, sin exigir una organización formal (ADR 0096); no se fusiona con otras. Las apps publicadas antes de este cambio no lo envían.', type: 'string', maxLength: 150, nullable: true, example: 'Agroservicios del Sur'),
                    new OA\Property(property: 'documento_identidad', description: 'Cédula de identidad, obligatoria (ADR 0093). `tipo` es opcional y solo puede ser `ci`, el valor por defecto (ADR 0098; `pasaporte` y `licencia_conducir` responden 422); `numero` de 4 a 20 caracteres y, si es `ci`, con la forma `1234567`, complemento y extensión opcionales (`1234567-1A LP`). Errores `422` en `documento_identidad`, `documento_identidad.tipo` o `documento_identidad.numero`. Si ese documento ya tiene una cuenta de este tipo responde `409 cuenta_ya_registrada`; si es de una persona con cuenta del otro tipo, la cuenta nueva se enlaza a ella (ADR 0046).', properties: [
                        new OA\Property(property: 'tipo', type: 'string', description: 'Solo `ci` (ADR 0098); `pasaporte` y `licencia_conducir` responden 422.', enum: ['ci'], nullable: true, example: 'ci'),
                        new OA\Property(property: 'numero', type: 'string', maxLength: 20, minLength: 4, example: '7654321 LP'),
                    ], type: 'object'),
                    new OA\Property(property: 'tipo', description: 'Ya no elige nada (ADR 0101, decisión del dueño del 2026-12-21): toda cuenta nueva es independiente, su propio operador. Se acepta cualquier valor de una app vieja, incluido `tercero`, y se ignora sin error.', type: 'string', nullable: true, example: 'independiente'),
                    new OA\Property(property: 'mayor_de_edad', description: 'Declaración «Soy mayor de 18 años»: debe ser `true`.', type: 'boolean', example: true),
                    new OA\Property(property: 'acepta_terminos_version', description: 'Versión de los términos que la app mostró (`GET /api/legal/vigentes`) y la persona aceptó. Se guarda con la fecha; si no llega, se anota la vigente. Nunca rechaza el registro (ADR 0108).', type: 'string', example: '2026-2'),
                    new OA\Property(property: 'acepta_privacidad_version', description: 'Versión de la privacidad que la app mostró y la persona aceptó; igual que la de los términos.', type: 'string', example: '2026-2'),
                    new OA\Property(property: 'uuid_dispositivo', description: 'UUID del dispositivo, el mismo que usará `POST /api/auth/token`.', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'nombre_dispositivo', type: 'string', nullable: true, example: 'Moto G84'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Proveedores'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Cuenta creada y sesión abierta: lo mismo que `POST /api/auth/token` más `proveedor` y `siguiente_paso`.',
                content: new OA\JsonContent(
                    required: ['token', 'token_type', 'usuario', 'rol', 'dispositivo', 'proveedor', 'siguiente_paso'],
                    properties: [
                        new OA\Property(property: 'token', description: 'Credencial del dispositivo, solo en esta respuesta.', type: 'string', example: '12|aB3cD4...'),
                        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                        new OA\Property(property: 'usuario', ref: '#/components/schemas/UsuarioCampo'),
                        new OA\Property(property: 'rol', ref: '#/components/schemas/RolActivo'),
                        new OA\Property(property: 'dispositivo', ref: '#/components/schemas/Dispositivo'),
                        new OA\Property(property: 'eliminacion', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/Eliminacion')]),
                        new OA\Property(property: 'legal_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/LegalPendiente')]),
                        new OA\Property(property: 'proveedor', ref: '#/components/schemas/Proveedor'),
                        new OA\Property(property: 'siguiente_paso', description: 'Qué sigue del registro, igual que en `GET /api/proveedores/mi`: en la cuenta recién creada, `subir_documentos`.', type: 'string', enum: ['listo', 'subir_documentos', 'registrar_dron', 'subir_fotos_dron', 'esperar_revision_dron', 'en_revision', 'corregir', 'suspendido', 'baja'], example: 'subir_documentos'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 409, description: 'El celular o el correo ya tiene una cuenta de proveedor (también el contacto opcional sin verificar): `codigo: cuenta_ya_registrada`, sin decir cuál chocó. No gasta el token; la persona inicia sesión.', content: new OA\JsonContent(ref: '#/components/schemas/CuentaYaRegistrada')),
            new OA\Response(response: 422, description: 'Datos inválidos; `codigo: token_de_verificacion_invalido` (token inexistente, vencido, usado, de otra app o de celular: la app vuelve a verificar el correo). `version_legal_desactualizada` ya no se responde aquí (ADR 0108); el esquema se conserva por las apps instaladas.', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: '#/components/schemas/ErrorValidacion'), new OA\Schema(ref: '#/components/schemas/VersionLegalDesactualizada'), new OA\Schema(ref: '#/components/schemas/ErrorDeCodigo')])),
            new OA\Response(response: 429, description: 'Demasiados registros desde la misma IP; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el acceso está apagado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function store(RegistrarProveedorPorCelularRequest $request, RegistroPorCelular $celular, RegistrarProveedorPorCelular $registrar): JsonResponse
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

        $proveedor = $resultado['proveedor'];
        $faltantes = $this->estadoDocumental->faltantes(TipoSujeto::Proveedor->value, $proveedor->id);

        return response()->json([
            ...$resultado['sesion'],
            'proveedor' => (new ProveedorResource($proveedor))->resolve($request),
            // Cuenta recién creada: sin dron todavía (lo pide el titular que opera drones propios).
            'siguiente_paso' => SiguientePasoDelRegistro::de($proveedor->estado, $faltantes, false)->value,
        ], 201);
    }
}
