<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api;

use App\Dominios\Proveedores\Aplicacion\EstadoDocumentalDeSujeto;
use App\Dominios\Proveedores\Aplicacion\RegistrarProveedorPorCelular;
use App\Dominios\Proveedores\Dominio\SiguientePasoDelRegistro;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorPorCelularRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\ProveedorResource;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\RegistroPorCelular;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * Registro público del proveedor por celular, sin usuario ni contraseña (ADR 0086). Adaptador delgado: la regla vive en
 * {@see RegistrarProveedorPorCelular}. Con el interruptor del acceso por celular apagado responde `503 canal_no_disponible`.
 */
final class RegistroProveedorPorCelularController
{
    public function __construct(private readonly EstadoDocumentalDeSujeto $estadoDocumental) {}

    #[OA\Post(
        path: '/api/proveedores/registro-por-celular',
        operationId: 'registrarProveedorPorCelular',
        description: 'Crea la cuenta de proveedor con el celular o el correo ya verificado, sin usuario ni contraseña (ADR 0086 y 0087). '
            .'El contacto verificado sale del `token_de_verificacion` (app `proveedor`, un solo uso): en la misma transacción se gasta el token, '
            .'se crea la cuenta con ese contacto verificado y, si se envía, el otro (`telefono` o `correo`) sin verificar, se guardan las aceptaciones y se emite el token de dispositivo. '
            .'Un registro que falla no gasta el token. La cuenta nace `pendiente` de aprobación (rol `proveedor`, más `operador` si es independiente); `siguiente_paso` dice lo que sigue '
            .'con la sesión abierta (documentos, dron). Con el acceso por celular apagado responde `503 canal_no_disponible`. '
            .'Es el único registro público de proveedores: el registro con usuario y contraseña se retiró (ADR 0086, etapa 3).',
        summary: 'Registro del proveedor por celular verificado',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token_de_verificacion', 'nombre', 'apellido', 'mayor_de_edad', 'acepta_terminos_version', 'acepta_privacidad_version', 'uuid_dispositivo'],
                properties: [
                    new OA\Property(property: 'token_de_verificacion', description: 'Token que entregó `POST /api/verificacion-celular/confirmar` (correo) o `POST /api/verificacion-celular/firebase` (celular) con `app: proveedor`.', type: 'string'),
                    new OA\Property(property: 'telefono', description: 'Celular opcional (E.164), sin verificar, cuando el token es de un correo. Si el token es de un celular se ignora: manda el del token.', type: 'string', maxLength: 30, nullable: true, example: '+59171234567'),
                    new OA\Property(property: 'correo', description: 'Correo opcional, sin verificar, cuando el token es de un celular. Si el token es de un correo se ignora: manda el del token.', type: 'string', format: 'email', maxLength: 255, nullable: true, example: 'rosa@correo.com'),
                    new OA\Property(property: 'nombre', type: 'string', example: 'Carlos'),
                    new OA\Property(property: 'apellido', type: 'string', example: 'Mamani'),
                    new OA\Property(property: 'tipo', description: '`independiente` (por defecto: es su propio operador) o `tercero`.', type: 'string', enum: ['independiente', 'tercero'], nullable: true, example: 'independiente'),
                    new OA\Property(property: 'mayor_de_edad', description: 'Declaración «Soy mayor de 18 años»: debe ser `true`.', type: 'boolean', example: true),
                    new OA\Property(property: 'acepta_terminos_version', description: 'Versión de los términos aceptada; debe ser la vigente (`GET /api/legal/vigentes`).', type: 'string', example: '2026-2'),
                    new OA\Property(property: 'acepta_privacidad_version', description: 'Versión de la privacidad aceptada; debe ser la vigente.', type: 'string', example: '2026-2'),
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
                        new OA\Property(property: 'siguiente_paso', description: 'Qué sigue del registro, igual que en `GET /api/proveedores/mi`: en la cuenta recién creada, `subir_documentos`.', type: 'string', enum: ['listo', 'subir_documentos', 'registrar_dron', 'subir_fotos_dron', 'en_revision', 'corregir', 'suspendido', 'baja'], example: 'subir_documentos'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 409, description: 'El celular o el correo ya tiene una cuenta de proveedor (también el contacto opcional sin verificar): `codigo: cuenta_ya_registrada`, sin decir cuál chocó. No gasta el token; la persona inicia sesión.', content: new OA\JsonContent(ref: '#/components/schemas/CuentaYaRegistrada')),
            new OA\Response(response: 422, description: 'Datos inválidos; `codigo: token_de_verificacion_invalido` (token inexistente, vencido, usado o de otra app: la app vuelve a verificar el celular) o `codigo: version_legal_desactualizada` (con las vigentes, para recargar los textos).', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: '#/components/schemas/ErrorValidacion'), new OA\Schema(ref: '#/components/schemas/VersionLegalDesactualizada'), new OA\Schema(ref: '#/components/schemas/ErrorDeCodigo')])),
            new OA\Response(response: 429, description: 'Demasiados registros desde la misma IP; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el acceso por celular está apagado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function store(RegistrarProveedorPorCelularRequest $request, RegistroPorCelular $celular, RegistrarProveedorPorCelular $registrar): JsonResponse
    {
        if (! $celular->activo()) {
            return response()->json([
                'message' => __('seguridad.codigos.canal_no_disponible'),
                'codigo' => 'canal_no_disponible',
                'canal' => CanalDeCodigo::Sms->value,
            ], 503);
        }

        try {
            $resultado = $registrar->ejecutar($request->validated());
        } catch (CuentaYaRegistrada $excepcion) {
            return response()->json($excepcion->cuerpo(), 409);
        } catch (VersionLegalDesactualizada|TokenDeVerificacionInvalido $excepcion) {
            return response()->json($excepcion->cuerpo(), 422);
        }

        $proveedor = $resultado['proveedor'];
        $faltantes = array_map(
            static fn ($tipo): string => $tipo->value,
            $this->estadoDocumental->faltantesDe(TipoSujeto::Proveedor, $proveedor->id),
        );

        return response()->json([
            ...$resultado['sesion'],
            'proveedor' => (new ProveedorResource($proveedor))->resolve($request),
            // Cuenta recién creada: sin dron todavía (lo pide el titular que opera drones propios).
            'siguiente_paso' => SiguientePasoDelRegistro::de($proveedor->estado, $faltantes, false)->value,
        ], 201);
    }
}
