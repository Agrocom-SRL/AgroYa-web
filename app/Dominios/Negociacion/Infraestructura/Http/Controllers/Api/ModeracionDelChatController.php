<?php

namespace App\Dominios\Negociacion\Infraestructura\Http\Controllers\Api;

use App\Dominios\Negociacion\Aplicacion\BloquearContraparte;
use App\Dominios\Negociacion\Aplicacion\ReportarChat;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Bloqueo;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use App\Dominios\Negociacion\Infraestructura\Http\Requests\ReportarChatRequest;
use App\Dominios\Negociacion\Infraestructura\Http\RespuestaDeNegociacion;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Reportar y bloquear en el chat (ADR 0047, puntos 15 a 18; política «Contenido de usuarios, conducta, reportes y bloqueos»).
 * Lo exigen Apple (1.2) y Google (contenido generado por usuarios). Solo las dos partes del servicio; otra cuenta recibe 404.
 * Requiere red. El servidor decide: la app pinta lo que dicen `estado`, `puede_reportar` y `puede_bloquear` de
 * `GET /api/solicitudes/{id}/mensajes` y no replica reglas.
 */
#[OA\Tag(name: 'Moderación del chat', description: 'Reportar un mensaje, una foto o la conversación, y bloquear o desbloquear a la otra parte de un servicio.')]
#[OA\Schema(
    schema: 'ReporteDelChat',
    title: 'Reporte del chat',
    description: 'Lo que la persona que reportó ve de su reporte. Nunca incluye datos de la persona reportada. Los reportes los atiende soporte desde el panel; resolverlo no avisa por esta API.',
    required: ['id', 'solicitud_id', 'objeto', 'motivo', 'estado', 'creado_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 12),
        new OA\Property(property: 'solicitud_id', type: 'integer'),
        new OA\Property(property: 'objeto', description: 'Un mensaje (de texto o una foto) o la conversación.', type: 'string', enum: ['mensaje', 'conversacion']),
        new OA\Property(property: 'mensaje_id', description: 'Solo si el objeto es `mensaje`.', type: 'integer', nullable: true),
        new OA\Property(property: 'motivo', type: 'string', enum: ['acoso_o_insultos', 'amenazas', 'contenido_sexual_o_violento', 'datos_de_terceros', 'estafa_o_pago_fuera', 'suplantacion', 'otro']),
        new OA\Property(property: 'detalle', type: 'string', maxLength: 280, nullable: true),
        new OA\Property(property: 'estado', type: 'string', enum: ['abierto', 'resuelto']),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'BloqueoDeChat',
    title: 'Bloqueo',
    description: 'Un bloqueo vigente de la cuenta. `contraparte` es el nombre de la otra parte (el proveedor, o el cliente).',
    required: ['id', 'solicitud_id', 'contraparte', 'bloqueado_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 4),
        new OA\Property(property: 'solicitud_id', description: 'La solicitud desde la que se bloqueó.', type: 'integer'),
        new OA\Property(property: 'contraparte', type: 'string', example: 'AgroFumiga SRL'),
        new OA\Property(property: 'bloqueado_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'desbloqueado_en', description: 'Solo en la respuesta de desbloquear.', type: 'string', format: 'date-time', nullable: true),
    ],
    type: 'object',
)]
final class ModeracionDelChatController
{
    use ActuaDeLaCuenta;

    private const string PERMISO = 'negociacion.mensaje.usar';

    public function __construct(
        private readonly IdentidadOperarioToken $identidad,
        private readonly ReportarChat $reportar,
        private readonly BloquearContraparte $contraparte,
    ) {}

    #[OA\Post(
        path: '/api/mensajes/{id}/reportar',
        operationId: 'reportarMensajeDelChat',
        description: 'Reporta un mensaje de texto o una foto del chat que escribió la otra parte, con un motivo del catálogo y un detalle opcional. `consentimiento` debe ser `true`: al reportar aceptas que soporte lea solo lo reportado y su contexto cercano; a quien reportas no se le dice quién fue. '
            .'Crea un reporte de conducta para soporte (responde en 24 horas hábiles). Idempotente por tu cuenta y el mensaje: reportar de nuevo algo que sigue abierto responde 200 con el mismo reporte. Funciona aunque el chat esté cerrado o bloqueado. No reportas tus propios mensajes ni las líneas de sistema (422 `mensaje_no_reportable`). Un mensaje de otra conversación responde 404.',
        summary: 'Reportar un mensaje o una foto',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['motivo', 'consentimiento'], properties: [
            new OA\Property(property: 'motivo', type: 'string', enum: ['acoso_o_insultos', 'amenazas', 'contenido_sexual_o_violento', 'datos_de_terceros', 'estafa_o_pago_fuera', 'suplantacion', 'otro']),
            new OA\Property(property: 'detalle', type: 'string', maxLength: 280, nullable: true),
            new OA\Property(property: 'consentimiento', description: 'Debe ser `true`.', type: 'boolean'),
        ], type: 'object')),
        tags: ['Moderación del chat'],
        parameters: [new OA\Parameter(name: 'id', description: 'Id del mensaje.', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Reporte creado.', content: new OA\JsonContent(required: ['reporte'], properties: [new OA\Property(property: 'reporte', ref: '#/components/schemas/ReporteDelChat')], type: 'object')),
            new OA\Response(response: 200, description: 'Ya lo habías reportado y sigue abierto: el mismo reporte.', content: new OA\JsonContent(required: ['reporte'], properties: [new OA\Property(property: 'reporte', ref: '#/components/schemas/ReporteDelChat')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no usa el chat.'),
            new OA\Response(response: 404, description: 'El mensaje no existe o no es de un servicio de la cuenta.'),
            new OA\Response(response: 422, description: 'Motivo fuera del catálogo, detalle de más de 280 caracteres, falta el consentimiento o el mensaje no se puede reportar (`mensaje_no_reportable`).', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function reportarMensaje(ReportarChatRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, self::PERMISO);
        $datos = $request->validated();

        try {
            [$reporte, $creado] = $this->reportar->reportarMensaje($this->usuarioId(), $id, $datos['motivo'], $datos['detalle'] ?? null, (bool) $datos['consentimiento']);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['reporte' => self::reporte($reporte)], $creado ? 201 : 200);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/chat/reportar',
        operationId: 'reportarConversacion',
        description: 'Reporta la conversación de un servicio, con un motivo del catálogo y un detalle opcional. `consentimiento` debe ser `true`: soporte podrá leer los últimos 50 mensajes mientras el reporte esté abierto. Idempotente por tu cuenta y la solicitud: reportar de nuevo la conversación que ya reportaste y sigue abierta responde 200 con el mismo reporte. Funciona aunque el chat esté cerrado o bloqueado. Solo las dos partes del servicio; otra cuenta recibe 404.',
        summary: 'Reportar la conversación',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ['motivo', 'consentimiento'], properties: [
            new OA\Property(property: 'motivo', type: 'string', enum: ['acoso_o_insultos', 'amenazas', 'contenido_sexual_o_violento', 'datos_de_terceros', 'estafa_o_pago_fuera', 'suplantacion', 'otro']),
            new OA\Property(property: 'detalle', type: 'string', maxLength: 280, nullable: true),
            new OA\Property(property: 'consentimiento', description: 'Debe ser `true`.', type: 'boolean'),
        ], type: 'object')),
        tags: ['Moderación del chat'],
        parameters: [new OA\Parameter(name: 'id', description: 'Id de la solicitud.', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Reporte creado.', content: new OA\JsonContent(required: ['reporte'], properties: [new OA\Property(property: 'reporte', ref: '#/components/schemas/ReporteDelChat')], type: 'object')),
            new OA\Response(response: 200, description: 'Ya la habías reportado y sigue abierto: el mismo reporte.', content: new OA\JsonContent(required: ['reporte'], properties: [new OA\Property(property: 'reporte', ref: '#/components/schemas/ReporteDelChat')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no usa el chat.'),
            new OA\Response(response: 404, description: 'La solicitud no es de la cuenta.'),
            new OA\Response(response: 422, description: 'Motivo fuera del catálogo, detalle de más de 280 caracteres o falta el consentimiento.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function reportarConversacion(ReportarChatRequest $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, self::PERMISO);
        $datos = $request->validated();

        try {
            [$reporte, $creado] = $this->reportar->reportarConversacion($this->usuarioId(), $id, $datos['motivo'], $datos['detalle'] ?? null, (bool) $datos['consentimiento']);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['reporte' => self::reporte($reporte)], $creado ? 201 : 200);
    }

    #[OA\Post(
        path: '/api/solicitudes/{id}/bloquear',
        operationId: 'bloquearContraparte',
        description: 'Bloquea a la otra parte del servicio, sin avisarle. El chat de esa solicitud se cierra para las dos partes (`solo_lectura` y `cerrado_por_bloqueo` en `GET /api/solicitudes/{id}/mensajes`) y, hacia adelante, dejan de verse entre ellos las solicitudes, las ofertas y los avisos: las negociaciones vigentes entre ambos se cierran sin aviso y el proveedor no ve ni puede ofertar las solicitudes del cliente. '
            .'Un servicio ya adjudicado o en ejecución sigue: se cierra, se cancela o se abre un reclamo por la vía normal. Si bloquea el cliente se bloquea al proveedor entero (la empresa), no a un operador. Idempotente: bloquear a quien ya está bloqueado responde 200 con el bloqueo vigente. Solo las dos partes del servicio; otra cuenta recibe 404.',
        summary: 'Bloquear a la otra parte',
        security: [['tokenDispositivo' => []]],
        tags: ['Moderación del chat'],
        parameters: [new OA\Parameter(name: 'id', description: 'Id de la solicitud.', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Bloqueo creado.', content: new OA\JsonContent(required: ['bloqueo'], properties: [new OA\Property(property: 'bloqueo', ref: '#/components/schemas/BloqueoDeChat')], type: 'object')),
            new OA\Response(response: 200, description: 'Ya estaban bloqueados: el bloqueo vigente.', content: new OA\JsonContent(required: ['bloqueo'], properties: [new OA\Property(property: 'bloqueo', ref: '#/components/schemas/BloqueoDeChat')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no usa el chat.'),
            new OA\Response(response: 404, description: 'La solicitud no es de la cuenta.'),
        ],
    )]
    public function bloquear(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, self::PERMISO);

        try {
            [$bloqueo, $creado] = $this->contraparte->bloquear($this->usuarioId(), $id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['bloqueo' => self::bloqueo($bloqueo, $this->contraparte->nombreDeLaContraparte($bloqueo))], $creado ? 201 : 200);
    }

    #[OA\Get(
        path: '/api/bloqueos',
        operationId: 'listarBloqueos',
        description: 'Las cuentas que bloqueaste y siguen bloqueadas («Cuentas bloqueadas»), de la más reciente a la más antigua. Solo ves los bloqueos que hiciste tú: quien fue bloqueado no tiene lista.',
        summary: 'Mis bloqueos vigentes',
        security: [['tokenDispositivo' => []]],
        tags: ['Moderación del chat'],
        responses: [
            new OA\Response(response: 200, description: 'Bloqueos vigentes.', content: new OA\JsonContent(required: ['bloqueos'], properties: [new OA\Property(property: 'bloqueos', type: 'array', items: new OA\Items(ref: '#/components/schemas/BloqueoDeChat'))], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no usa el chat.'),
        ],
    )]
    public function bloqueos(Request $request): JsonResponse
    {
        $this->exigirPermiso($request, self::PERMISO);

        return response()->json(['bloqueos' => array_map(
            static fn (array $fila): array => self::bloqueo($fila['bloqueo'], $fila['contraparte']),
            $this->contraparte->listar($this->usuarioId()),
        )]);
    }

    #[OA\Post(
        path: '/api/bloqueos/{id}/desbloquear',
        operationId: 'desbloquearContraparte',
        description: 'Deshace un bloqueo que hiciste tú. Desbloquear no reabre las negociaciones cerradas ni los avisos que se perdieron; el chat de la solicitud vuelve a abrirse si su plazo sigue vigente. Idempotente: repetirlo responde 200 con el bloqueo ya deshecho. Un bloqueo que no es tuyo responde 404.',
        summary: 'Desbloquear',
        security: [['tokenDispositivo' => []]],
        tags: ['Moderación del chat'],
        parameters: [new OA\Parameter(name: 'id', description: 'Id del bloqueo.', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Bloqueo deshecho.', content: new OA\JsonContent(required: ['bloqueo'], properties: [new OA\Property(property: 'bloqueo', ref: '#/components/schemas/BloqueoDeChat')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'El rol del token no usa el chat.'),
            new OA\Response(response: 404, description: 'El bloqueo no existe o no es tuyo.'),
        ],
    )]
    public function desbloquear(Request $request, int $id): JsonResponse
    {
        $this->exigirPermiso($request, self::PERMISO);

        try {
            $bloqueo = $this->contraparte->desbloquear($this->usuarioId(), $id);
        } catch (NegociacionInvalida $excepcion) {
            return RespuestaDeNegociacion::de($excepcion);
        }

        return response()->json(['bloqueo' => self::bloqueo($bloqueo, $this->contraparte->nombreDeLaContraparte($bloqueo))]);
    }

    /** @return array<string, mixed> */
    private static function reporte(Reporte $reporte): array
    {
        return [
            'id' => $reporte->id,
            'solicitud_id' => $reporte->solicitud_id,
            'objeto' => $reporte->objeto->value,
            'mensaje_id' => $reporte->mensaje_id,
            'motivo' => $reporte->motivo->value,
            'detalle' => $reporte->detalle,
            'estado' => $reporte->estado->value,
            'creado_en' => $reporte->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private static function bloqueo(Bloqueo $bloqueo, string $contraparte): array
    {
        return [
            'id' => $bloqueo->id,
            'solicitud_id' => $bloqueo->solicitud_id,
            'contraparte' => $contraparte,
            'bloqueado_en' => $bloqueo->created_at->toIso8601String(),
            'desbloqueado_en' => $bloqueo->desbloqueado_en?->toIso8601String(),
        ];
    }
}
