<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\AccesoPorCelularActivo;
use App\Dominios\Seguridad\Aplicacion\ConfirmarVerificacionDeCelular;
use App\Dominios\Seguridad\Aplicacion\IniciarVerificacionDeCelular;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Dominio\Excepciones\DemasiadosCodigos;
use App\Dominios\Seguridad\Dominio\Excepciones\FalloDeEnvioDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\ConfirmarVerificacionDeCelularRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\IniciarVerificacionDeCelularRequest;
use App\Dominios\Seguridad\Infraestructura\Http\RespuestasDeCodigo;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OpenApi\Attributes as OA;

/**
 * Verificación del celular por código de un solo uso, sin sesión (ADR 0086). Adaptador delgado: la regla vive en
 * {@see IniciarVerificacionDeCelular} y {@see ConfirmarVerificacionDeCelular}. El inicio responde igual para cualquier
 * número; ninguna respuesta lleva el código. Con el interruptor apagado las dos rutas responden `503 canal_no_disponible`.
 */
final class VerificacionDeCelularController
{
    #[OA\Post(
        path: '/api/verificacion-celular/iniciar',
        operationId: 'iniciarVerificacionDeCelular',
        description: 'Envía por SMS un código de 6 dígitos al celular (vence a los 10 minutos, un solo código vigente por teléfono y app). '
            .'Responde igual para cualquier número, tenga o no cuenta. Reenviar es volver a llamar a este endpoint cuando llegue `reenviar_en`. '
            .'`503 canal_no_disponible` (`canal: sms`) si el SMS no está disponible: hoy, en producción, siempre, porque el proveedor de SMS está pendiente (ADR 0086); también con el acceso apagado o si el proveedor rechaza el envío.',
        summary: 'Iniciar la verificación del celular por código de un solo uso',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['telefono', 'app'],
                properties: [
                    new OA\Property(property: 'telefono', description: 'Celular en E.164 o celular de Bolivia.', type: 'string', example: '70012345'),
                    new OA\Property(property: 'app', type: 'string', enum: ['cliente', 'proveedor'], example: 'cliente'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 202,
                description: 'Código enviado (siempre igual).',
                content: new OA\JsonContent(required: ['verificacion_id', 'expira_en', 'reenviar_en'], properties: [
                    new OA\Property(property: 'verificacion_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'expira_en', description: 'Fecha ISO 8601 en que vence el código.', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'reenviar_en', description: 'Fecha ISO 8601 desde la que se puede pedir otro código.', type: 'string', format: 'date-time'),
                ], type: 'object'),
            ),
            new OA\Response(response: 422, description: 'Datos inválidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
            new OA\Response(response: 429, description: 'Demasiadas solicitudes (por IP: 5 por minuto y 20 por hora; por teléfono: 5 por hora) o reenvío antes de 30 segundos; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function iniciar(IniciarVerificacionDeCelularRequest $request, AccesoPorCelularActivo $acceso, IniciarVerificacionDeCelular $iniciar): JsonResponse
    {
        if (! $acceso->activo()) {
            return RespuestasDeCodigo::de(new CanalNoDisponible(CanalDeCodigo::Sms));
        }

        $datos = $request->validated();

        try {
            $iniciada = $iniciar->ejecutar((string) $datos['telefono'], (string) $datos['app']);
        } catch (CanalNoDisponible|DemasiadosCodigos $falla) {
            return RespuestasDeCodigo::de($falla);
        } catch (FalloDeEnvioDeCodigo $falla) {
            // Sin detalles del proveedor hacia la app: el mismo cuerpo que un canal sin configurar.
            return RespuestasDeCodigo::de(new CanalNoDisponible($falla->canal));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['telefono' => __('validation.regex', ['attribute' => 'teléfono'])]);
        }

        return response()->json([
            'verificacion_id' => $iniciada->verificacionId,
            'expira_en' => $iniciada->expiraEn->toIso8601String(),
            'reenviar_en' => $iniciada->reenviarEn->toIso8601String(),
        ], 202);
    }

    #[OA\Post(
        path: '/api/verificacion-celular/confirmar',
        operationId: 'confirmarVerificacionDeCelular',
        description: 'Confirma el código de 6 dígitos y entrega el `token_de_verificacion` (40 caracteres, un solo uso, atado al teléfono y a la app) '
            .'que el registro canjea. Cualquier fallo (código errado, vencido, ya usado, sin intentos o verificación inexistente) responde igual: `422 codigo_invalido`.',
        summary: 'Confirmar el código de un solo uso del celular',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['verificacion_id', 'codigo'],
                properties: [
                    new OA\Property(property: 'verificacion_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'codigo', description: 'Seis dígitos.', type: 'string', example: '123456'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Celular verificado.',
                content: new OA\JsonContent(required: ['token_de_verificacion', 'token_vence_en'], properties: [
                    new OA\Property(property: 'token_de_verificacion', type: 'string', example: 'x7Kq...'),
                    new OA\Property(property: 'token_vence_en', description: 'Fecha ISO 8601 en que vence el token.', type: 'string', format: 'date-time'),
                ], type: 'object'),
            ),
            new OA\Response(response: 422, description: '`codigo_invalido` o datos inválidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(response: 429, description: 'Demasiadas solicitudes por IP (30 por hora); reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 60))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el acceso por celular está apagado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function confirmar(ConfirmarVerificacionDeCelularRequest $request, AccesoPorCelularActivo $acceso, ConfirmarVerificacionDeCelular $confirmar): JsonResponse
    {
        if (! $acceso->activo()) {
            return RespuestasDeCodigo::de(new CanalNoDisponible(CanalDeCodigo::Sms));
        }

        $datos = $request->validated();

        try {
            $resultado = $confirmar->ejecutar((string) $datos['verificacion_id'], (string) $datos['codigo']);
        } catch (CodigoInvalido $falla) {
            return RespuestasDeCodigo::de($falla);
        }

        return response()->json([
            'token_de_verificacion' => $resultado['token_de_verificacion'],
            'token_vence_en' => $resultado['token_vence_en']->toIso8601String(),
        ]);
    }
}
