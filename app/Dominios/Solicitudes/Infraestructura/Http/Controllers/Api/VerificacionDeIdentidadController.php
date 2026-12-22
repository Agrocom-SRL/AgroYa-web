<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Api;

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Http\RechazoDeDominio;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Solicitudes\Aplicacion\VerificacionDeCliente;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CargarVerificacionDeClienteRequest;
use App\Dominios\Verificacion\Contratos\DocumentoInvalido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

/**
 * Verificación de identidad del cliente (ADR 0046, puntos 13 a 16): ver su estado y subir la selfie y el documento. Adaptador
 * delgado (ADR 0008): la regla vive en {@see VerificacionDeCliente}. El alcance sale del token; el original de las fotos nunca se
 * descarga por la API (solo lo ve quien tiene el permiso en el panel; la cuenta ve su vista previa por URL firmada, ADR 0073) y su contenido no entra a logs ni a la bitácora.
 */
#[OA\Schema(
    schema: 'DocumentoDeVerificacion',
    title: 'Foto de la verificación de identidad',
    description: 'La selfie o un lado de la cédula que la cuenta subió, con el estado de su revisión y su vista previa. El original no se descarga por la API.',
    required: ['id', 'tipo', 'estado', 'motivo_rechazo', 'subido_en', 'url_miniatura', 'url_media'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 41),
        new OA\Property(property: 'tipo', description: '`selfie`, `cedula_anverso` o `cedula_reverso`. `documento_identidad` es el documento histórico (carnet, licencia de conducir o pasaporte) de una cuenta aprobada antes del ADR 0098: ya no se sube, pero sigue valiendo.', type: 'string', enum: ['selfie', 'cedula_anverso', 'cedula_reverso', 'documento_identidad'], example: 'selfie'),
        new OA\Property(property: 'estado', type: 'string', enum: ['en_revision', 'aprobado', 'rechazado', 'vencido'], example: 'en_revision'),
        new OA\Property(property: 'motivo_rechazo', description: 'Por qué se rechazó la foto; `null` si no fue rechazada.', type: 'string', nullable: true),
        new OA\Property(property: 'subido_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'url_miniatura', description: 'URL relativa, firmada y de corta vida de la miniatura (ADR 0073), la misma de `requisitos`. `null` si el archivo no tiene vista previa (PDF o HEIC sin conversión) o la foto ya no es una versión visible del requisito (un rechazo anterior).', type: 'string', nullable: true, example: '/api/documentos/41/vista?variante=miniatura&expires=1765000000&signature=abc'),
        new OA\Property(property: 'url_media', description: 'URL relativa, firmada y de corta vida del tamaño medio (ADR 0073). `null` en los mismos casos que `url_miniatura`.', type: 'string', nullable: true),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'VerificacionDeIdentidad',
    title: 'Verificación de identidad del cliente',
    description: 'Estado de la verificación de la cuenta de cliente: lo que falta, lo que sigue y las fotos subidas. Usa los mismos valores de `siguiente_paso` y `documentos_faltantes` que `GET /api/proveedores/mi`.',
    required: ['estado', 'motivo_rechazo', 'siguiente_paso', 'documentos_faltantes', 'documentos_por_subir', 'verificada_por_oficina', 'requisitos', 'documentos'],
    properties: [
        new OA\Property(property: 'estado', description: 'Estado de aprobación de la cuenta (ADR 0046): solo `aprobado` publica y negocia.', type: 'string', enum: ['pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja'], example: 'pendiente'),
        new OA\Property(property: 'motivo_rechazo', description: 'Motivo con que un administrador rechazó la cuenta; solo con `estado` `rechazado`.', type: 'string', nullable: true),
        new OA\Property(property: 'siguiente_paso', description: '`subir_documentos` (falta subir la selfie o el documento, o hay que subir de nuevo una rechazada), `en_revision` (todo subido: espera a un administrador), `corregir` (cuenta rechazada: sube de nuevo lo observado y vuelve sola a revisión al completarlo), `suspendido`, `baja` o `listo` (aprobada). `inicio` es terminal y solo lo responde la subida de una foto (`PUT /api/verificacion/selfie` y `/documento`) cuando la cuenta, pendiente o aprobada, ya no tiene nada más por subir: la app sigue al inicio sin esperar la revisión (entrar no exige documentos aprobados, ADR 0066).', type: 'string', enum: ['listo', 'subir_documentos', 'en_revision', 'corregir', 'suspendido', 'baja', 'inicio'], example: 'subir_documentos'),
        new OA\Property(property: 'documentos_faltantes', description: 'Tipos obligatorios sin una foto aprobada y vigente, de `selfie`, `cedula_anverso` y `cedula_reverso` (ADR 0098), los mismos del operador. Un `documento_identidad` histórico aprobado cubre el anverso y el reverso: una cuenta aprobada con él no los tiene como faltantes. Una foto ya subida y en revisión sigue contando acá (todavía no tiene aprobación vigente); lo que la persona tiene pendiente de verdad es `documentos_por_subir`.', type: 'array', items: new OA\Items(type: 'string', enum: ['selfie', 'cedula_anverso', 'cedula_reverso']), example: ['selfie', 'cedula_anverso', 'cedula_reverso']),
        new OA\Property(property: 'documentos_por_subir', description: 'Lo que la persona todavía tiene que subir: los `documentos_faltantes` sin una foto en revisión. Una foto enviada sale de esta lista al instante (ya espera la revisión de un administrador); vuelve si se rechaza. Vacío cuando `siguiente_paso` es `en_revision`, `inicio` o `listo`: es lo que corta el recordatorio de documentos (igual que `GET /api/proveedores/mi`).', type: 'array', items: new OA\Items(type: 'string', enum: ['selfie', 'cedula_anverso', 'cedula_reverso']), example: []),
        new OA\Property(property: 'verificada_por_oficina', description: 'Verdadero si la oficina comprobó su identidad en persona y aprobó la cuenta sin selfie ni cédula: la app le pide completarlos al entrar. No bloquea la cuenta.', type: 'boolean', example: false),
        new OA\Property(property: 'requisitos', description: 'Un requisito por foto pedida (`selfie`, `cedula_anverso`, `cedula_reverso`; ADR 0098), con su `estado` (`sin_subir`, `pendiente_verificacion` (en revisión), `aprobado`, `rechazado` con `version_actual.motivo_rechazo`, o `vencido`) y sus versiones (ADR 0073). Un requisito cubierto por un `documento_identidad` histórico aprobado no aparece: aparece el histórico, aprobado y no obligatorio. Cada requisito trae la vigente aprobada, el reemplazo pendiente de verificación (no reemplaza a la vigente hasta que un administrador lo apruebe y no cambia el estado de la cuenta), las URL firmadas de vista previa y las `acciones` que permite el servidor.', type: 'array', items: new OA\Items(ref: '#/components/schemas/RequisitoDocumental')),
        new OA\Property(property: 'documentos', description: 'Fotos subidas, la más reciente primero (sin las anuladas ni archivadas). Una foto nueva reemplaza a la que nadie revisó todavía; si ya hay una vigente aprobada, queda pendiente de verificación.', type: 'array', items: new OA\Items(ref: '#/components/schemas/DocumentoDeVerificacion')),
    ],
    type: 'object',
)]
final class VerificacionDeIdentidadController
{
    private const PERMISO = 'solicitudes.cliente.gestionar';

    public function __construct(
        private readonly VerificacionDeCliente $verificacion,
        private readonly IdentidadOperarioToken $identidad,
    ) {}

    #[OA\Get(
        path: '/api/verificacion',
        operationId: 'verMiVerificacion',
        description: 'Estado de la verificación de identidad de la cuenta de cliente: el estado de la cuenta, lo que falta subir, qué sigue y las fotos con su revisión. '
            .'Es la misma forma que usa el proveedor (`siguiente_paso`, `documentos_faltantes`). Solo cuentas de cliente; una de proveedor recibe 403. Responde aunque la cuenta no esté aprobada.',
        summary: 'Mi verificación de identidad',
        security: [['tokenDispositivo' => []]],
        tags: ['Clientes'],
        responses: [
            new OA\Response(response: 200, description: 'Estado de la verificación.', content: new OA\JsonContent(required: ['verificacion'], properties: [new OA\Property(property: 'verificacion', ref: '#/components/schemas/VerificacionDeIdentidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no es de cliente.'),
            new OA\Response(response: 404, description: 'La cuenta no tiene ficha de cliente.'),
        ],
    )]
    public function show(Request $request): JsonResponse
    {
        $this->exigirCliente($request);

        try {
            return response()->json(['verificacion' => $this->verificacion->estado($this->usuarioId())]);
        } catch (SolicitudInvalida $excepcion) {
            return RechazoDeDominio::respuesta($excepcion);
        }
    }

    #[OA\Put(
        path: '/api/verificacion/selfie',
        operationId: 'subirSelfieDeVerificacion',
        description: 'Sube la selfie de la verificación (imagen JPG, PNG, WebP, HEIC, HEIF, AVIF o GIF, hasta 50 MB; no PDF), tomada con la cámara en el momento: la app no ofrece galería para ella y es distinta de la foto de perfil. '
            .'`capturada_en` es el instante en que la tomó; el servidor no acepta una captura de hace más de 10 minutos ni del futuro (422). Va como `multipart/form-data` y queda `en_revision`. '
            .'Reemplaza a la selfie que nadie revisó todavía; si ya hay una aprobada (vigente), la nueva queda pendiente de verificación y la vigente sigue valiendo, sin cambiar el estado de la cuenta (ADR 0073). Una cuenta rechazada que completa lo que le faltaba vuelve sola a la cola de revisión. '
            .'Cada cuenta sube su propia selfie: no se reutiliza la de otra cuenta de la persona. La copia local de la app se borra al subirla.',
        summary: 'Subir la selfie de mi verificación',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['archivo', 'capturada_en'], properties: [
            new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
            new OA\Property(property: 'capturada_en', description: 'Cuándo se tomó la selfie con la cámara, en ISO 8601 con zona.', type: 'string', format: 'date-time', example: '2026-12-08T10:15:00-04:00'),
        ], type: 'object'))),
        tags: ['Clientes'],
        responses: [
            new OA\Response(response: 200, description: 'Selfie recibida, en revisión. Devuelve el estado de la verificación.', content: new OA\JsonContent(required: ['verificacion'], properties: [new OA\Property(property: 'verificacion', ref: '#/components/schemas/VerificacionDeIdentidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no es de cliente.'),
            new OA\Response(response: 404, description: 'La cuenta no tiene ficha de cliente.'),
            new OA\Response(response: 422, description: 'Archivo inválido, selfie no reciente o cuenta suspendida o dada de baja.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function selfie(CargarVerificacionDeClienteRequest $request): JsonResponse
    {
        return $this->cargar($request, TipoDocumento::Selfie);
    }

    #[OA\Put(
        path: '/api/verificacion/documento',
        operationId: 'subirDocumentoDeVerificacion',
        description: 'Sube una foto de un lado de la cédula de identidad (`tipo`: `cedula_anverso` o `cedula_reverso`, ADR 0098; imagen JPG, PNG, WebP, HEIC, HEIF, AVIF o GIF, o PDF, hasta 50 MB, igual que el operador), tomada con la cámara. '
            .'La licencia de conducir y el pasaporte ya no se aceptan: otro `tipo` responde 422 en `tipo`. Va como `multipart/form-data` y queda `en_revision`. Reemplaza al documento que nadie revisó todavía; si ya hay uno aprobado (vigente), el nuevo queda pendiente de verificación y el vigente sigue valiendo (ADR 0073). '
            .'Una cuenta rechazada que completa lo que le faltaba vuelve sola a la cola de revisión. Cada cuenta sube su propio documento. La copia local de la app se borra al subirlo.',
        summary: 'Subir un lado de la cédula de mi verificación',
        security: [['tokenDispositivo' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['tipo', 'archivo'], properties: [
            new OA\Property(property: 'tipo', description: 'Qué lado de la cédula es.', type: 'string', enum: ['cedula_anverso', 'cedula_reverso'], example: 'cedula_anverso'),
            new OA\Property(property: 'archivo', type: 'string', format: 'binary'),
        ], type: 'object'))),
        tags: ['Clientes'],
        responses: [
            new OA\Response(response: 200, description: 'Documento recibido, en revisión. Devuelve el estado de la verificación.', content: new OA\JsonContent(required: ['verificacion'], properties: [new OA\Property(property: 'verificacion', ref: '#/components/schemas/VerificacionDeIdentidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no es de cliente.'),
            new OA\Response(response: 404, description: 'La cuenta no tiene ficha de cliente.'),
            new OA\Response(response: 422, description: 'Tipo ausente o no aceptado (`errors.tipo`), archivo inválido o cuenta suspendida o dada de baja.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function documento(CargarVerificacionDeClienteRequest $request): JsonResponse
    {
        return $this->cargar($request, TipoDocumento::from((string) $request->validated('tipo')));
    }

    #[OA\Delete(
        path: '/api/verificacion/documentos/{id}',
        operationId: 'anularDocumentoDeVerificacion',
        description: 'Anula (retira) una foto que nadie revisó todavía: un reemplazo pendiente siempre (cancela el pedido y la vigente sigue valiendo); una primera foto, solo mientras la cuenta no está aprobada. '
            .'La foto vigente aprobada no se anula. Responde la verificación actualizada.',
        summary: 'Anula una foto sin revisar',
        security: [['tokenDispositivo' => []]],
        tags: ['Clientes'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Foto anulada.', content: new OA\JsonContent(required: ['verificacion'], properties: [new OA\Property(property: 'verificacion', ref: '#/components/schemas/VerificacionDeIdentidad')], type: 'object')),
            new OA\Response(response: 401, description: 'Token ausente o revocado.'),
            new OA\Response(response: 403, description: 'La cuenta no es de cliente.'),
            new OA\Response(response: 404, description: 'La foto no existe o no es de esta cuenta.'),
            new OA\Response(response: 422, description: 'La foto ya no se puede anular.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorValidacion')),
        ],
    )]
    public function anular(Request $request, int $id): JsonResponse
    {
        $this->exigirCliente($request);

        try {
            return response()->json(['verificacion' => $this->verificacion->anular($this->usuarioId(), $id)]);
        } catch (SolicitudInvalida|DocumentoInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion, $excepcion instanceof DocumentoInvalido ? 'documento' : null);
        }
    }

    private function cargar(CargarVerificacionDeClienteRequest $request, TipoDocumento $tipo): JsonResponse
    {
        $this->exigirCliente($request);

        $capturadaEn = $request->filled('capturada_en') ? Carbon::parse((string) $request->input('capturada_en')) : null;

        try {
            $estado = $this->verificacion->cargar($this->usuarioId(), $tipo->value, $request->file('archivo'), $capturadaEn);
        } catch (SolicitudInvalida|DocumentoInvalido $excepcion) {
            return RechazoDeDominio::respuesta($excepcion, $excepcion instanceof DocumentoInvalido ? 'archivo' : null);
        }

        return response()->json(['verificacion' => $estado]);
    }

    private function exigirCliente(Request $request): void
    {
        abort_unless($this->identidad->tienePermiso($request, self::PERMISO), 403, __('aprobacion.errores.sin_permiso'));
    }

    private function usuarioId(): int
    {
        return (int) Auth::guard('sanctum')->id();
    }
}
