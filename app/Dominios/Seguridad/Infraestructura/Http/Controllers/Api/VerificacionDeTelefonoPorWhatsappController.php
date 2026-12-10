<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\ConsultarVerificacionDeTelefono;
use App\Dominios\Seguridad\Aplicacion\IniciarVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\VerificacionIniciada;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\IniciarVerificacionDeTelefonoRequest;
use App\Dominios\Seguridad\Infraestructura\Http\RespuestasDeCodigo;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Verificar el teléfono por WhatsApp «a la inversa» (ADR 0071): la app muestra un código y abre WhatsApp con el texto ya
 * escrito hacia el número de la empresa; el webhook comprueba que el mensaje venga del número declarado. Sirve al registro
 * (sin sesión, antes de crear la cuenta) y a la cuenta que ya existe (con sesión).
 */
#[OA\Schema(
    schema: 'VerificacionDeTelefonoIniciada',
    required: ['verificacion_id', 'codigo', 'texto', 'enlace_whatsapp', 'numero_empresa', 'expira_en'],
    properties: [
        new OA\Property(property: 'verificacion_id', description: 'Para el sondeo.', type: 'string', format: 'uuid'),
        new OA\Property(property: 'codigo', description: 'Seis dígitos que la persona debe enviar.', type: 'string', example: '482913'),
        new OA\Property(property: 'texto', description: 'El mensaje que debe enviar, con el código.', type: 'string', example: 'Verifico mi número en AgroYa. Mi código es 482913'),
        new OA\Property(property: 'enlace_whatsapp', description: 'Abre WhatsApp con `texto` escrito hacia el número de la empresa (`https://wa.me/<numero>?text=...`).', type: 'string'),
        new OA\Property(property: 'numero_empresa', description: 'Número de la empresa (E.164), por si la app no puede abrir el enlace y debe mostrarlo.', type: 'string', example: '+59177316593'),
        new OA\Property(property: 'expira_en', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'EstadoDeVerificacionDeTelefono',
    required: ['estado'],
    properties: [
        new OA\Property(property: 'estado', type: 'string', enum: ['pendiente', 'verificada', 'vencida']),
        new OA\Property(property: 'token_de_verificacion', description: 'Solo en el registro y solo en la PRIMERA consulta con `estado: verificada`: un solo uso, vence en 30 minutos (`token_vence_en`). Se envía en `POST /api/clientes/registro` o `/api/proveedores/registro`. Si la respuesta se pierde, hay que verificar de nuevo.', type: 'string', nullable: true),
        new OA\Property(property: 'token_vence_en', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
final class VerificacionDeTelefonoPorWhatsappController
{
    public function __construct(
        private readonly IniciarVerificacionDeTelefono $iniciar,
        private readonly ConsultarVerificacionDeTelefono $consultar,
    ) {}

    #[OA\Post(
        path: '/api/registro/telefono',
        operationId: 'iniciarVerificacionDeTelefonoDelRegistro',
        description: 'Primer paso del registro (ADR 0071): la persona escribe su celular y la app recibe un código para enviar por WhatsApp al número de la empresa. '
            .'No dice si el teléfono ya tiene cuenta: la respuesta es la misma para cualquier número (el `409 cuenta_ya_registrada` aparece recién al registrar). '
            .'Límites por IP y por teléfono. Pedir otra verificación para el mismo teléfono anula la anterior. Vigencia: 10 minutos.',
        summary: 'Empezar la verificación del teléfono por WhatsApp (registro)',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['telefono'], properties: [new OA\Property(property: 'telefono', type: 'string', example: '+591 70012345')], type: 'object')),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 201, description: 'Verificación iniciada.', content: new OA\JsonContent(ref: '#/components/schemas/VerificacionDeTelefonoIniciada')),
            new OA\Response(response: 422, description: 'Teléfono inválido.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
            new OA\Response(response: 429, description: 'Demasiados intentos; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el número de la empresa no está configurado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function iniciarRegistro(IniciarVerificacionDeTelefonoRequest $request): JsonResponse
    {
        try {
            return $this->respuesta($this->iniciar->ejecutar((string) $request->validated('telefono')));
        } catch (CanalNoDisponible $falla) {
            return RespuestasDeCodigo::de($falla);
        }
    }

    #[OA\Get(
        path: '/api/registro/telefono/{verificacion_id}',
        operationId: 'consultarVerificacionDeTelefonoDelRegistro',
        description: 'Sondeo de la app cada 2 o 3 segundos mientras la persona envía el mensaje (ADR 0071). Con `estado: verificada` entrega el `token_de_verificacion` UNA sola vez.',
        summary: 'Sondear la verificación del teléfono por WhatsApp (registro)',
        tags: ['Seguridad'],
        parameters: [new OA\Parameter(name: 'verificacion_id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'Estado.', content: new OA\JsonContent(ref: '#/components/schemas/EstadoDeVerificacionDeTelefono')),
            new OA\Response(response: 404, description: 'La verificación no existe.'),
            new OA\Response(response: 429, description: 'Sondeo demasiado seguido; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', schema: new OA\Schema(type: 'integer', minimum: 1, example: 5))]),
        ],
    )]
    public function consultarRegistro(string $verificacionId): JsonResponse
    {
        return $this->estado($this->consultar->ejecutar($verificacionId));
    }

    #[OA\Post(
        path: '/api/cuenta/telefono/verificacion/whatsapp',
        operationId: 'iniciarVerificacionDeTelefonoDeLaCuenta',
        description: 'Verifica por WhatsApp «a la inversa» el teléfono de una cuenta que ya existe (ADR 0071), sin bloquear nada: la app la pide mientras `telefono_verificado` sea falso. '
            .'Mismo flujo del registro, sobre el teléfono de la cuenta; al enviar el mensaje el servidor marca `telefono_verificado_en` y no hay token.',
        summary: 'Empezar la verificación por WhatsApp del teléfono de mi cuenta',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 201, description: 'Verificación iniciada.', content: new OA\JsonContent(ref: '#/components/schemas/VerificacionDeTelefonoIniciada')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 409, description: '`telefono_ya_verificado`.'),
            new OA\Response(response: 422, description: '`sin_destino`: la cuenta no tiene teléfono.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(response: 429, description: 'Demasiados intentos; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el número de la empresa no está configurado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function iniciarCuenta(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);

        if ($usuario->telefono_verificado_en !== null) {
            return response()->json(['message' => __('seguridad.codigos.telefono_verificado'), 'codigo' => 'telefono_ya_verificado'], 409);
        }

        if ($usuario->telefono === null || $usuario->telefono === '') {
            return RespuestasDeCodigo::sinDestino('teléfono');
        }

        try {
            return $this->respuesta($this->iniciar->ejecutar($usuario->telefono, $usuario->id));
        } catch (CanalNoDisponible $falla) {
            return RespuestasDeCodigo::de($falla);
        }
    }

    #[OA\Get(
        path: '/api/cuenta/telefono/verificacion/whatsapp/{verificacion_id}',
        operationId: 'consultarVerificacionDeTelefonoDeLaCuenta',
        description: 'Sondeo de la verificación de MI cuenta (ADR 0071). Sin token: al verificarse, `GET /api/cuenta/mis-datos` ya trae `telefono_verificado: true`.',
        summary: 'Sondear la verificación por WhatsApp del teléfono de mi cuenta',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        parameters: [new OA\Parameter(name: 'verificacion_id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'Estado.', content: new OA\JsonContent(ref: '#/components/schemas/EstadoDeVerificacionDeTelefono')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 404, description: 'La verificación no existe o es de otra cuenta.'),
            new OA\Response(response: 429, description: 'Sondeo demasiado seguido; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', schema: new OA\Schema(type: 'integer', minimum: 1, example: 5))]),
        ],
    )]
    public function consultarCuenta(Request $request, string $verificacionId): JsonResponse
    {
        return $this->estado($this->consultar->ejecutar($verificacionId, $this->usuario($request)->id));
    }

    private function respuesta(VerificacionIniciada $iniciada): JsonResponse
    {
        return response()->json([
            'verificacion_id' => $iniciada->verificacionId,
            'codigo' => $iniciada->codigo,
            'texto' => $iniciada->texto,
            'enlace_whatsapp' => $iniciada->enlaceWhatsapp,
            'numero_empresa' => $iniciada->numeroEmpresa,
            'expira_en' => $iniciada->expiraEn->toIso8601String(),
        ], 201);
    }

    /** @param  array{estado: string, token_de_verificacion: ?string, token_vence_en: ?CarbonInterface}|null  $estado */
    private function estado(?array $estado): JsonResponse
    {
        if ($estado === null) {
            return response()->json(['message' => __('seguridad.verificacion_whatsapp.no_existe')], 404);
        }

        return response()->json([
            'estado' => $estado['estado'],
            'token_de_verificacion' => $estado['token_de_verificacion'],
            'token_vence_en' => $estado['token_vence_en']?->toIso8601String(),
        ]);
    }

    private function usuario(Request $request): SecUser
    {
        /** @var SecUser $usuario */
        $usuario = $request->user();

        return $usuario;
    }
}
