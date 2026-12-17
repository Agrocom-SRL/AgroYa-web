<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\VerificarContactoDeRecuperacion;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Dominio\Excepciones\ContactoEnUso;
use App\Dominios\Seguridad\Dominio\Excepciones\DemasiadosCodigos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\ConfirmarVerificacionDeCorreoRequest;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\SolicitarVerificacionDeCorreoRequest;
use App\Dominios\Seguridad\Infraestructura\Http\RespuestasDeCodigo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Contactos desde el perfil (ADR 0087, paso 4, y 0089): agregar, cambiar y verificar el correo con un código del servidor.
 * El celular ya no se verifica (el SMS se retiró). Adaptador delgado: la regla vive en {@see VerificarContactoDeRecuperacion}.
 */
final class ContactoDeRecuperacionController
{
    public function __construct(private readonly VerificarContactoDeRecuperacion $verificar) {}

    #[OA\Post(
        path: '/api/cuenta/correo/verificacion',
        operationId: 'pedirCodigoParaVerificarCorreo',
        description: 'Envía un código de 6 dígitos al `correo` que la cuenta quiere agregar, cambiar o verificar (ADR 0087, paso 4). El código queda atado a ese '
            .'correo: se confirma con `POST /api/cuenta/correo/verificacion/confirmar` enviando el mismo correo. Hasta confirmar, la cuenta no cambia. '
            .'Vence a los 10 minutos, se usa una vez y admite 5 intentos. Límites: por IP 5 por minuto y 20 por hora; por correo 5 por hora; por cuenta '
            .'10 por hora en esta ruta y el cupo de códigos de la cuenta (3 por hora y 10 por día, 30 segundos entre envíos por correo).',
        summary: 'Pedir un código para verificar mi correo',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['correo'],
                properties: [new OA\Property(property: 'correo', type: 'string', format: 'email', maxLength: 150, example: 'luis@correo.com')],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 202,
                description: 'Código enviado.',
                content: new OA\JsonContent(
                    required: ['message', 'destino'],
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Te enviamos un código. Revisa el medio que elegiste.'),
                        new OA\Property(property: 'destino', description: 'Adónde fue, enmascarado.', type: 'string', example: 'lu•••@correo.com'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 409, description: '`correo_ya_verificado` (ese correo ya es el verificado de la cuenta) o `correo_en_uso` (lo tiene otra cuenta del mismo tipo; no se dice cuál).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(response: 422, description: 'Correo inválido.'),
            new OA\Response(response: 429, description: '`demasiados_codigos` o `reenvio_demasiado_pronto`. Trae `Retry-After`.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo'), headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar.', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
            new OA\Response(response: 503, description: '`canal_no_disponible`: el correo no está configurado.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
        ],
    )]
    public function pedirCodigoDeCorreo(SolicitarVerificacionDeCorreoRequest $request): JsonResponse
    {
        try {
            $destino = $this->verificar->pedirCodigoDeCorreo($this->usuario($request), $request->correo());
        } catch (ContactoEnUso $falla) {
            return response()->json($falla->cuerpo(), 409);
        } catch (CanalNoDisponible|DemasiadosCodigos $falla) {
            return RespuestasDeCodigo::de($falla);
        }

        return $destino === null
            ? response()->json(['message' => __('seguridad.contacto.correo_ya_verificado'), 'codigo' => 'correo_ya_verificado'], 409)
            : response()->json(['message' => __('seguridad.codigos.codigo_enviado'), 'destino' => $destino], 202);
    }

    #[OA\Post(
        path: '/api/cuenta/correo/verificacion/confirmar',
        operationId: 'confirmarVerificacionDeCorreo',
        description: 'Confirma el código enviado al `correo` (el mismo de la solicitud): ese correo queda como el de la cuenta y verificado (`correo_verificado`), '
            .'y sirve para entrar y recuperar la cuenta. Si reemplaza a otro correo verificado, el anterior recibe un aviso. Un código errado gasta un intento.',
        summary: 'Confirmar el código de verificación del correo',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['correo', 'codigo'],
                properties: [
                    new OA\Property(property: 'correo', type: 'string', format: 'email', maxLength: 150, example: 'luis@correo.com'),
                    new OA\Property(property: 'codigo', type: 'string', example: '482913'),
                ],
                type: 'object',
            ),
        ),
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Correo verificado.',
                content: new OA\JsonContent(
                    required: ['message', 'correo', 'correo_verificado_en'],
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Tu correo quedó verificado.'),
                        new OA\Property(property: 'correo', type: 'string', format: 'email', example: 'luis@correo.com'),
                        new OA\Property(property: 'correo_verificado_en', type: 'string', format: 'date-time'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 409, description: '`correo_en_uso`: otra cuenta del mismo tipo tomó ese correo mientras tanto.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(response: 422, description: '`codigo_invalido` (errado, vencido, usado, de otro correo o con los intentos agotados) o datos inválidos.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorDeCodigo')),
            new OA\Response(response: 429, description: 'Demasiados intentos (por IP); reintentar tras `Retry-After` segundos.'),
        ],
    )]
    public function confirmarCorreo(ConfirmarVerificacionDeCorreoRequest $request): JsonResponse
    {
        try {
            $cuenta = $this->verificar->confirmarCorreo($this->usuario($request), $request->correo(), (string) $request->validated('codigo'));
        } catch (CodigoInvalido $falla) {
            return RespuestasDeCodigo::de($falla);
        } catch (ContactoEnUso $falla) {
            return response()->json($falla->cuerpo(), 409);
        }

        return response()->json([
            'message' => __('seguridad.contacto.correo_verificado'),
            'correo' => $cuenta->email,
            'correo_verificado_en' => $cuenta->correo_verificado_en?->toIso8601String(),
        ]);
    }

    private function usuario(Request $request): SecUser
    {
        /** @var SecUser $usuario */
        $usuario = $request->user();

        return $usuario;
    }
}
