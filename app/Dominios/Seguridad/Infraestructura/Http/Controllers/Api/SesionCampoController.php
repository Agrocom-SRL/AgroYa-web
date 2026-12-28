<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api;

use App\Dominios\Seguridad\Aplicacion\EliminarMiCuenta;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Aplicacion\RevocarTokenDispositivo;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\DispositivoResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\EliminacionResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\RolActivoResource;
use App\Dominios\Seguridad\Infraestructura\Http\Resources\UsuarioCampoResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Sesión de la app de campo (HU-03): consultar, renovar y cerrar el token del
 * dispositivo. El token se emite solo por `POST /api/sesion/por-celular` (ADR 0086, etapa 3). Adaptador delgado (ADR 0008) — la regla de negocio
 * (con qué rol queda operando el dispositivo, qué pasa con el token anterior)
 * vive en {@see EmitirTokenDispositivo}, no acá.
 */
#[OA\SecurityScheme(
    securityScheme: 'tokenDispositivo',
    type: 'http',
    description: 'Token por dispositivo emitido por `POST /api/sesion/por-celular` (HU-03, ADR 0086). Se envía como '
        .'`Authorization: Bearer {token}`. Vence tras `SANCTUM_INACTIVIDAD_MINUTOS` minutos sin uso '
        .'(90 días por defecto; cada uso renueva el plazo, ADR 0087), al cerrar sesión o eliminar la cuenta, o si se lo revoca desde el panel o si la cuenta o el rol con '
        .'el que se emitió dejan de estar vigentes.',
    scheme: 'bearer',
)]
#[OA\Tag(
    name: 'Seguridad',
    description: 'Sesión de la app de campo por token de dispositivo (especificación §13).',
)]
final class SesionCampoController
{
    public function __construct(
        private readonly EmitirTokenDispositivo $emitirToken,
        private readonly RevocarTokenDispositivo $revocarToken,
        private readonly EliminarMiCuenta $eliminacion,
        private readonly AceptacionesLegales $aceptaciones,
    ) {}

    #[OA\Get(
        path: '/api/auth/sesion',
        operationId: 'verSesionCampo',
        description: 'Quién es el operario, con qué rol opera y desde qué dispositivo. La app la '
            .'consulta al reconectarse para saber si su token sigue vigente: un token revocado, una '
            .'cuenta deshabilitada o un rol que le sacaron devuelven 401 acá.',
        summary: 'Datos de la sesión del dispositivo',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Sesión vigente.',
                content: new OA\JsonContent(
                    required: ['usuario', 'rol', 'dispositivo'],
                    properties: [
                        new OA\Property(property: 'usuario', ref: '#/components/schemas/UsuarioCampo'),
                        new OA\Property(property: 'rol', ref: '#/components/schemas/RolActivo'),
                        new OA\Property(property: 'dispositivo', ref: '#/components/schemas/Dispositivo'),
                        new OA\Property(property: 'eliminacion', description: 'La solicitud de eliminar la cuenta si está vigente (`solicitada` o `pospuesta`, en gracia); `null` si no hay (nunca solicitada, cancelada o ejecutada). La API siempre lo envía. Con una solicitud vigente la sesión es restringida: solo `GET /api/auth/sesion`, `POST /api/auth/renovar`, `GET /api/cuenta/eliminacion`, `POST /api/cuenta/eliminacion/cancelar` y `DELETE /api/auth/token` responden; lo demás da `403 cuenta_en_eliminacion`. La app muestra «Conservar mi cuenta» sin una consulta extra.', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/Eliminacion')]),
                        new OA\Property(property: 'legal_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/LegalPendiente')]),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente, revocado o ya sin rol válido.'),
        ],
    )]
    public function show(Request $request): JsonResponse
    {
        $usuario = $this->usuarioAutenticado($request);
        $token = $this->tokenActual($usuario);

        return response()->json([
            'usuario' => new UsuarioCampoResource($usuario),
            'rol' => new RolActivoResource($token->rol),
            'dispositivo' => new DispositivoResource($token),
            'eliminacion' => EliminacionResource::de($this->eliminacion->vigente($usuario)),
            'legal_pendiente' => $this->aceptaciones->pendientesDe($usuario->id),
        ]);
    }

    #[OA\Post(
        path: '/api/auth/renovar',
        operationId: 'renovarTokenDispositivo',
        description: 'Emite un token nuevo, con la vigencia completa, para el MISMO dispositivo y revoca el token con el que se hizo el '
            .'request. La app lo usa para que la sesión por biometría no pida un código nuevo cada 30 días: tras el desbloqueo local '
            .'(la biometría nunca llega al servidor) reutiliza el token guardado y, cuando le quedan pocos días (`dispositivo.expira_en`), '
            .'lo renueva. Un token ya caducado o revocado no se renueva (`401`): la persona vuelve a entrar con su celular y el código '
            .'de un solo uso (`POST /api/sesion/por-celular`). La cuenta debe seguir habilitada. El valor en claro se devuelve UNA sola vez.',
        summary: 'Renueva el token del dispositivo actual',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Token nuevo; el anterior dejó de valer.',
                content: new OA\JsonContent(
                    required: ['token', 'token_type', 'usuario', 'rol', 'dispositivo'],
                    properties: [
                        new OA\Property(property: 'token', description: 'Credencial completa, para el header `Authorization: Bearer`.', type: 'string', example: '13|aB3cD4...'),
                        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                        new OA\Property(property: 'usuario', ref: '#/components/schemas/UsuarioCampo'),
                        new OA\Property(property: 'rol', ref: '#/components/schemas/RolActivo'),
                        new OA\Property(property: 'dispositivo', ref: '#/components/schemas/Dispositivo'),
                        new OA\Property(property: 'eliminacion', description: 'La solicitud de eliminar la cuenta si está vigente (`solicitada` o `pospuesta`, en gracia); `null` si no hay (nunca solicitada, cancelada o ejecutada). La API siempre lo envía. Con una solicitud vigente la sesión es restringida: solo `GET /api/auth/sesion`, `POST /api/auth/renovar`, `GET /api/cuenta/eliminacion`, `POST /api/cuenta/eliminacion/cancelar` y `DELETE /api/auth/token` responden; lo demás da `403 cuenta_en_eliminacion`. La app muestra «Conservar mi cuenta» sin una consulta extra.', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/Eliminacion')]),
                        new OA\Property(property: 'legal_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/LegalPendiente')]),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Token ausente, caducado o revocado, o la cuenta ya no puede entrar.'),
            new OA\Response(response: 429, description: 'Más de 10 renovaciones por minuto; reintentar tras `Retry-After` segundos.', headers: [new OA\Header(header: 'Retry-After', description: 'Segundos para reintentar, según la ventana real del límite (cupo por hora o día, intervalo entre códigos, bloqueo del login o frecuencia por IP).', schema: new OA\Schema(type: 'integer', minimum: 1, example: 30))]),
        ],
    )]
    public function renovar(Request $request): JsonResponse
    {
        $usuario = $this->usuarioAutenticado($request);
        $actual = $this->tokenActual($usuario);

        $resultado = $this->emitirToken->ejecutar(
            usuario: $usuario,
            uuidDispositivo: $actual->uuid_dispositivo,
            nombreDispositivo: $actual->nombre_dispositivo,
            idRolDeseado: $actual->rol_id,
        );

        /** @var SecTokenDispositivo $token */
        $token = $resultado->token;

        return response()->json([
            'token' => $resultado->tokenPlano,
            'token_type' => 'Bearer',
            'usuario' => new UsuarioCampoResource($usuario),
            'rol' => new RolActivoResource($token->rol),
            'dispositivo' => new DispositivoResource($token),
            'eliminacion' => EliminacionResource::de($this->eliminacion->vigente($usuario)),
            'legal_pendiente' => $this->aceptaciones->pendientesDe($usuario->id),
        ], 201);
    }

    #[OA\Delete(
        path: '/api/auth/token',
        operationId: 'cerrarSesionCampo',
        description: 'Cierra la sesión de ESTE dispositivo revocando el token con el que se hizo el '
            .'request. Un dispositivo nunca puede cerrar la sesión de otro: para eso está la '
            .'pantalla de revocación del panel.',
        summary: 'Cierra la sesión del dispositivo actual',
        security: [['tokenDispositivo' => []]],
        tags: ['Seguridad'],
        responses: [
            new OA\Response(response: 204, description: 'Sesión cerrada; el token deja de valer de inmediato.'),
            new OA\Response(response: 401, description: 'Token ausente o ya revocado.'),
        ],
    )]
    public function destroy(Request $request): JsonResponse
    {
        $usuario = $this->usuarioAutenticado($request);

        $this->revocarToken->ejecutar($this->tokenActual($usuario), $usuario);

        return response()->json(status: 204);
    }

    private function usuarioAutenticado(Request $request): SecUser
    {
        /** @var SecUser $usuario */
        $usuario = $request->user();

        return $usuario;
    }

    /**
     * Token con el que se autenticó este request. Lo puebla el guard de
     * Sanctum vía `withAccessToken()`, así que dentro de una ruta
     * `auth:sanctum` nunca es nulo.
     */
    private function tokenActual(SecUser $usuario): SecTokenDispositivo
    {
        /** @var SecTokenDispositivo $token */
        $token = $usuario->currentAccessToken();

        return $token;
    }
}
