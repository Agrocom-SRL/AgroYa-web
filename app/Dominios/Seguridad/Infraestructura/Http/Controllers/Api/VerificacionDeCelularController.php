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
 * Verificación por código de un solo uso enviado al correo, sin sesión (ADR 0089, que retira el SMS de los ADR 0086 y
 * 0087). Adaptador delgado: la regla vive en {@see IniciarVerificacionDeCelular} y {@see ConfirmarVerificacionDeCelular}.
 * La ruta conserva su nombre histórico. El inicio responde igual para cualquier correo; ninguna respuesta lleva el código.
 * Con el interruptor apagado las dos rutas responden `503 canal_no_disponible`.
 */
final class VerificacionDeCelularController
{
    /** `iniciar` envió un código por correo: la app lo pide y llama a `confirmar`. */
    public const MODO_CODIGO = 'codigo';

    #[OA\Post(
        path: '/api/verificacion-celular/iniciar',
        operationId: 'iniciarVerificacionDeCelular',
        description: 'Envía al `correo` un código de 6 dígitos (ADR 0089: el correo es el único canal; el SMS se retiró). Vence a los 10 minutos y hay un solo código vigente por correo y app. '
            .'Responde `modo: codigo` con `verificacion_id`, `expira_en` y `reenviar_en`; la app llama a `confirmar`. Reenviar es volver a llamar cuando llegue `reenviar_en`. '
            .'Responde igual para cualquier correo, tenga o no cuenta. '
            .'Si llega `telefono` o `canal: sms` responde siempre `422 canal_no_disponible` con `canal: sms`. '
            .'`503 canal_no_disponible` (con `canal: correo`) con el correo sin SMTP configurado, con el acceso apagado o si el servidor de correo rechaza el envío.',
        summary: 'Iniciar la verificación del correo por código de un solo uso',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['correo', 'app'],
                properties: [
                    new OA\Property(property: 'correo', description: 'Correo al que llega el código.', type: 'string', format: 'email', example: 'ana@example.com'),
                    new OA\Property(property: 'canal', description: 'Opcional; solo `correo`. `sms` responde `422 canal_no_disponible`.', type: 'string', enum: ['correo'], example: 'correo'),
                    new OA\Property(property: 'app', type: 'string', enum: ['cliente', 'proveedor'], example: 'cliente'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 202,
                description: 'Código enviado. Siempre igual para cualquier correo.',
                content: new OA\JsonContent(required: ['modo', 'verificacion_id', 'expira_en', 'reenviar_en'], properties: [
                    new OA\Property(property: 'modo', description: 'Siempre `codigo`: llega un código por correo y se confirma en `confirmar`.', type: 'string', enum: ['codigo'], example: 'codigo'),
                    new OA\Property(property: 'verificacion_id', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'expira_en', description: 'Fecha ISO 8601 en que vence el código.', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'reenviar_en', description: 'Fecha ISO 8601 desde la que se puede pedir otro código.', type: 'string', format: 'date-time'),
                ], type: 'object'),
            ),
            new OA\Response(response: 422, description: 'Datos inválidos, o `canal_no_disponible` (con `canal: sms`) si llegó `telefono` o `canal: sms`.', content: new OA\JsonContent(oneOf: [new OA\Schema(ref: '#/components/schemas/ErrorValidacion'), new OA\Schema(ref: '#/components/schemas/ErrorDeCodigo')])),
            new OA\Response(response: 429, description: 'Demasiadas solicitudes (por IP: 5 por minuto y 20 por hora; por correo: 5 por hora) o reenvío antes de 30 segundos; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function iniciar(IniciarVerificacionDeCelularRequest $request, AccesoPorCelularActivo $acceso, IniciarVerificacionDeCelular $iniciar): JsonResponse
    {
        // El SMS se retiró (ADR 0089): un celular o `canal: sms` responden siempre lo mismo, antes de mirar nada más.
        if ($request->pideSms()) {
            return RespuestasDeCodigo::smsRetirado();
        }

        if (! $acceso->activo()) {
            return RespuestasDeCodigo::de(new CanalNoDisponible(CanalDeCodigo::Correo));
        }

        $datos = $request->validated();

        try {
            $iniciada = $iniciar->ejecutar(null, (string) $datos['app'], (string) $datos['correo'], CanalDeCodigo::Correo);
        } catch (CanalNoDisponible|DemasiadosCodigos $falla) {
            return RespuestasDeCodigo::de($falla);
        } catch (FalloDeEnvioDeCodigo $falla) {
            // Sin detalles del proveedor hacia la app: el mismo cuerpo que un canal sin configurar.
            return RespuestasDeCodigo::de(new CanalNoDisponible($falla->canal));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['correo' => __('validation.email', ['attribute' => 'correo'])]);
        }

        return response()->json([
            'modo' => self::MODO_CODIGO,
            'verificacion_id' => $iniciada->verificacionId,
            'expira_en' => $iniciada->expiraEn->toIso8601String(),
            'reenviar_en' => $iniciada->reenviarEn->toIso8601String(),
        ], 202);
    }

    #[OA\Post(
        path: '/api/verificacion-celular/confirmar',
        operationId: 'confirmarVerificacionDeCelular',
        description: 'Confirma el código de 6 dígitos y entrega el `token_de_verificacion` (40 caracteres, un solo uso, atado al correo y a la app) '
            .'que el registro canjea. Cualquier fallo (código errado, vencido, ya usado, sin intentos o verificación inexistente) responde igual: `422 codigo_invalido`.',
        summary: 'Confirmar el código de un solo uso del correo',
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
                description: 'Correo verificado.',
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
            return RespuestasDeCodigo::de(new CanalNoDisponible(CanalDeCodigo::Correo));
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
