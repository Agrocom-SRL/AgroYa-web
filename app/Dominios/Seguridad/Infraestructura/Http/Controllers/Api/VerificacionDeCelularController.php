<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\AccesoPorCelularActivo;
use App\Dominios\Seguridad\Aplicacion\CanjearTokenDeFirebase;
use App\Dominios\Seguridad\Aplicacion\ConfirmarVerificacionDeCelular;
use App\Dominios\Seguridad\Aplicacion\IniciarVerificacionDeCelular;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Dominio\Excepciones\DemasiadosCodigos;
use App\Dominios\Seguridad\Dominio\Excepciones\FalloDeEnvioDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\TokenDeFirebaseInvalido;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\CanjearTokenDeFirebaseRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\ConfirmarVerificacionDeCelularRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\IniciarVerificacionDeCelularRequest;
use App\Dominios\Seguridad\Infraestructura\Http\RespuestasDeCodigo;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;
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
    /** `iniciar` envió un código propio (correo): la app lo pide y llama a `confirmar`. */
    public const MODO_CODIGO = 'codigo';

    /** `iniciar` con celular: la app envía y valida el SMS con Firebase y llama a `firebase`. */
    public const MODO_FIREBASE = 'firebase';

    #[OA\Post(
        path: '/api/verificacion-celular/iniciar',
        operationId: 'iniciarVerificacionDeCelular',
        description: 'El servidor decide cómo se verifica el destino (ADR 0087, paso 3). Se manda `telefono` o `correo`, uno solo; `canal` es opcional y tiene que corresponder al destino (`sms` con `telefono`, `correo` con `correo`). '
            .'Con `correo`: envía un código de 6 dígitos (vence a los 10 minutos, un solo código vigente por destino y app) y responde `modo: codigo` con `verificacion_id`, `expira_en` y `reenviar_en`; la app llama a `confirmar`. Reenviar es volver a llamar cuando llegue `reenviar_en`. '
            .'Con `telefono`: la API no envía SMS; responde solo `modo: firebase` y la app envía y valida el SMS con Firebase Phone Auth y canjea el ID token en `POST /api/verificacion-celular/firebase`. '
            .'Responde igual para cualquier celular o correo, tenga o no cuenta. '
            .'`503 canal_no_disponible` (con el `canal`) con el correo sin SMTP configurado, con el acceso apagado o si el proveedor rechaza el envío.',
        summary: 'Iniciar la verificación del celular o del correo por código de un solo uso',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['app'],
                properties: [
                    new OA\Property(property: 'telefono', description: 'Celular en E.164 o celular de Bolivia. Obligatorio si no viene `correo`; no se manda junto con él.', type: 'string', example: '70012345'),
                    new OA\Property(property: 'correo', description: 'Correo. Obligatorio si no viene `telefono`.', type: 'string', format: 'email', example: 'ana@example.com'),
                    new OA\Property(property: 'canal', description: 'Opcional: por dónde va el código. Tiene que corresponder al destino; si falta, sale del destino.', type: 'string', enum: ['sms', 'correo'], example: 'sms'),
                    new OA\Property(property: 'app', type: 'string', enum: ['cliente', 'proveedor'], example: 'cliente'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 202,
                description: 'Siempre igual para el mismo tipo de destino. `modo: codigo` (correo) trae `verificacion_id`, `expira_en` y `reenviar_en`; `modo: firebase` (celular) no trae nada más.',
                content: new OA\JsonContent(required: ['modo'], properties: [
                    new OA\Property(property: 'modo', description: '`codigo`: llega un código propio, se confirma en `confirmar`. `firebase`: verificar el celular con Firebase Phone Auth y canjear el ID token en `firebase`.', type: 'string', enum: ['codigo', 'firebase'], example: 'codigo'),
                    new OA\Property(property: 'verificacion_id', description: 'Solo con `modo: codigo`.', type: 'string', format: 'uuid'),
                    new OA\Property(property: 'expira_en', description: 'Solo con `modo: codigo`. Fecha ISO 8601 en que vence el código.', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'reenviar_en', description: 'Solo con `modo: codigo`. Fecha ISO 8601 desde la que se puede pedir otro código.', type: 'string', format: 'date-time'),
                ], type: 'object'),
            ),
            new OA\Response(response: 422, description: 'Datos inválidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
            new OA\Response(response: 429, description: 'Demasiadas solicitudes (por IP: 5 por minuto y 20 por hora; por celular o correo: 5 por hora) o reenvío antes de 30 segundos; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function iniciar(IniciarVerificacionDeCelularRequest $request, AccesoPorCelularActivo $acceso, IniciarVerificacionDeCelular $iniciar): JsonResponse
    {
        if (! $acceso->activo()) {
            return RespuestasDeCodigo::de(new CanalNoDisponible(CanalDeCodigo::Sms));
        }

        $datos = $request->validated();
        $telefono = isset($datos['telefono']) && $datos['telefono'] !== '' ? (string) $datos['telefono'] : null;

        // El servidor decide el canal (ADR 0087, paso 3): el celular se verifica con Firebase Phone Auth en la app. No se
        // crea nada ni se busca la cuenta: la respuesta es la misma para cualquier celular válido.
        if ($telefono !== null && ($datos['canal'] ?? 'sms') === 'sms') {
            if (NumeroDeTelefono::normalizar($telefono) === null) {
                throw ValidationException::withMessages(['telefono' => __('validation.regex', ['attribute' => 'teléfono'])]);
            }

            return response()->json(['modo' => self::MODO_FIREBASE], 202);
        }

        try {
            $correo = $telefono === null && isset($datos['correo']) ? (string) $datos['correo'] : null;
            $canal = isset($datos['canal']) ? CanalDeCodigo::from((string) $datos['canal']) : null;
            $iniciada = $iniciar->ejecutar($telefono, (string) $datos['app'], $correo, $canal);
        } catch (CanalNoDisponible|DemasiadosCodigos $falla) {
            return RespuestasDeCodigo::de($falla);
        } catch (FalloDeEnvioDeCodigo $falla) {
            // Sin detalles del proveedor hacia la app: el mismo cuerpo que un canal sin configurar.
            return RespuestasDeCodigo::de(new CanalNoDisponible($falla->canal));
        } catch (InvalidArgumentException) {
            $campo = $telefono !== null ? 'telefono' : 'correo';

            throw ValidationException::withMessages([$campo => __('validation.regex', ['attribute' => $campo === 'telefono' ? 'teléfono' : 'correo'])]);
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

    #[OA\Post(
        path: '/api/verificacion-celular/firebase',
        operationId: 'canjearTokenDeFirebase',
        description: 'Canjea el ID token de Firebase Phone Auth (la app envió y validó el SMS con el SDK de Firebase) por el mismo `token_de_verificacion` que entrega `confirmar`, '
            .'atado al celular del token (`phone_number`) y a la app; se usa igual en `POST /api/sesion/por-celular` y en los registros por celular. '
            .'La API verifica la firma RS256 con las claves públicas de Google, `aud` e `iss` del proyecto de Firebase, `exp`, `iat`, `auth_time` (no más de 10 minutos), `sub` y el proveedor `phone`. '
            .'Cualquier falla del token responde igual: `422 firebase_token_invalido`. No revela si el celular tiene cuenta (ADR 0087, paso 3).',
        summary: 'Canjear el ID token de Firebase Phone Auth por el token de verificación',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['firebase_id_token', 'app'],
                properties: [
                    new OA\Property(property: 'firebase_id_token', description: 'ID token de Firebase (`User.getIdToken()`) recién emitido tras validar el SMS.', type: 'string', example: 'eyJhbGciOiJSUzI1NiIs...'),
                    new OA\Property(property: 'app', type: 'string', enum: ['cliente', 'proveedor'], example: 'cliente'),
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
            new OA\Response(response: 422, description: '`firebase_token_invalido` o datos inválidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(response: 429, description: 'Demasiadas solicitudes (por IP: 5 por minuto y 20 por hora; por celular: 5 por hora); reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 60))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el acceso por celular está apagado o no se pudieron leer las claves públicas de Google.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function firebase(CanjearTokenDeFirebaseRequest $request, AccesoPorCelularActivo $acceso, CanjearTokenDeFirebase $canjear): JsonResponse
    {
        if (! $acceso->activo()) {
            return RespuestasDeCodigo::de(new CanalNoDisponible(CanalDeCodigo::Sms));
        }

        $datos = $request->validated();

        try {
            $telefono = $canjear->telefono((string) $datos['firebase_id_token']);
        } catch (TokenDeFirebaseInvalido $falla) {
            return response()->json($falla->cuerpo(), 422);
        } catch (CanalNoDisponible $falla) {
            return RespuestasDeCodigo::de($falla);
        }

        // 5 canjes por hora por celular: recién aquí se conoce el número.
        $clave = 'verificacion-celular-firebase|telefono|'.sha1($telefono);
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            return response()->json(
                ['message' => __('seguridad.codigos.demasiados'), 'codigo' => 'demasiados_codigos'],
                429,
                ['Retry-After' => (string) max(1, RateLimiter::availableIn($clave))],
            );
        }
        RateLimiter::hit($clave, 3600);

        $resultado = $canjear->emitir($telefono, (string) $datos['app']);

        return response()->json([
            'token_de_verificacion' => $resultado['token_de_verificacion'],
            'token_vence_en' => $resultado['token_vence_en']->toIso8601String(),
        ]);
    }
}
