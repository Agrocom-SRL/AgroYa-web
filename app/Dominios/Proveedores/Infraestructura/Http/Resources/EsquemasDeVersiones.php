<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Resources;

use OpenApi\Attributes as OA;

/**
 * Esquemas del contrato de versiones de documentos (ADR 0073). Solo documentan: el cuerpo lo arma `VersionesDeDocumento`.
 */
#[OA\Schema(
    schema: 'AccionesDeVersion',
    description: 'Lo que el servidor permite hacer con esta versión; la app muestra o esconde los botones según esto y no replica reglas.',
    required: ['puede_reemplazar', 'puede_anular'],
    properties: [
        new OA\Property(property: 'puede_reemplazar', description: 'Se puede subir una versión nueva. Si ya hay una vigente aprobada, la nueva queda pendiente de verificación y no la reemplaza.', type: 'boolean'),
        new OA\Property(property: 'puede_anular', description: 'Se puede retirar. Una versión que pide reemplazar a la vigente siempre; una primera versión solo mientras la cuenta no está aprobada. Nunca la vigente.', type: 'boolean'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'VersionDeDocumento',
    description: 'Una versión (un archivo subido) de un requisito documental. `url_miniatura` y `url_media` son URL relativas y firmadas de corta vida (se unen a la base de la API y cargan sin token); el original nunca llega a la app.',
    required: ['id', 'estado', 'version', 'es_vigente', 'es_reemplazo', 'subido_en', 'subido_por', 'bytes', 'tipo_archivo', 'tiene_vista_previa', 'acciones'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 40),
        new OA\Property(property: 'estado', description: 'Estado del documento, compatible con la API anterior.', type: 'string', enum: ['en_revision', 'aprobado', 'rechazado', 'vencido', 'anulado', 'archivado']),
        new OA\Property(property: 'version', description: '`pendiente_verificacion` (`en_revision`), `aprobado` (la vigente), `rechazado`, `vencido`, `anulado` o `archivado` (reemplazada por otra aprobada).', type: 'string', enum: ['pendiente_verificacion', 'aprobado', 'rechazado', 'vencido', 'anulado', 'archivado']),
        new OA\Property(property: 'es_vigente', type: 'boolean'),
        new OA\Property(property: 'es_reemplazo', description: 'Pide reemplazar a `reemplaza_a_id`.', type: 'boolean'),
        new OA\Property(property: 'reemplaza_a_id', type: 'integer', nullable: true),
        new OA\Property(property: 'motivo_rechazo', type: 'string', nullable: true),
        new OA\Property(property: 'vence_en', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'subido_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'subido_por', description: 'Quién la subió: `usuario` (la app) u `oficina` (el panel).', type: 'string', enum: ['usuario', 'oficina']),
        new OA\Property(property: 'verificado_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'bytes', type: 'integer', example: 182044),
        new OA\Property(property: 'tipo_archivo', type: 'string', enum: ['imagen', 'pdf', 'otro']),
        new OA\Property(property: 'tiene_vista_previa', description: 'Si hay miniatura que pintar; si es `false`, la app muestra un ícono del tipo de archivo.', type: 'boolean'),
        new OA\Property(property: 'url_miniatura', type: 'string', nullable: true),
        new OA\Property(property: 'url_media', type: 'string', nullable: true),
        new OA\Property(property: 'acciones', ref: '#/components/schemas/AccionesDeVersion'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'RequisitoDocumental',
    description: 'Un requisito documental (tipo y página) con sus versiones: la vigente, el reemplazo que espera verificación y el último reemplazo rechazado. '
        .'Mientras un reemplazo espera, la vigente sigue valiendo y el estado de la cuenta no cambia.',
    required: ['tipo', 'pagina', 'obligatorio', 'estado', 'vigente', 'reemplazo_pendiente', 'reemplazo_rechazado', 'version_actual', 'puede_subir'],
    properties: [
        new OA\Property(property: 'tipo', type: 'string', example: 'cedula_anverso'),
        new OA\Property(property: 'pagina', type: 'integer', example: 1),
        new OA\Property(property: 'obligatorio', type: 'boolean'),
        new OA\Property(property: 'estado', description: 'Resumen del requisito: `aprobado` si hay vigente; si no, el de su versión actual; `sin_subir` si no hay nada.', type: 'string', enum: ['sin_subir', 'pendiente_verificacion', 'aprobado', 'rechazado', 'vencido']),
        new OA\Property(property: 'vigente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/VersionDeDocumento')]),
        new OA\Property(property: 'reemplazo_pendiente', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/VersionDeDocumento')]),
        new OA\Property(property: 'reemplazo_rechazado', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/VersionDeDocumento')]),
        new OA\Property(property: 'version_actual', description: 'Lo que hay que mostrar: la vigente o, sin vigente, la versión sin revisar o la rechazada más reciente.', nullable: true, allOf: [new OA\Schema(ref: '#/components/schemas/VersionDeDocumento')]),
        new OA\Property(property: 'puede_subir', type: 'boolean'),
    ],
    type: 'object',
)]
final class EsquemasDeVersiones {}
