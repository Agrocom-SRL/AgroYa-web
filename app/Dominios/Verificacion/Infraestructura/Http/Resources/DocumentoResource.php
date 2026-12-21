<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Resources;

use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * Nunca expone `archivo_ref`: el archivo es privado y solo lo ven
 * administradores y soporte desde el panel (política de verificación).
 *
 * @mixin Documento
 */
#[OA\Schema(
    schema: 'DocumentoProveedor',
    title: 'Documento de verificación',
    description: 'Documento con vencimiento de un proveedor, operador o dron. El archivo no se descarga por la API.',
    required: ['id', 'sujeto_tipo', 'sujeto_id', 'tipo', 'estado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 40),
        new OA\Property(property: 'sujeto_tipo', type: 'string', enum: ['proveedor', 'operador', 'dron'], example: 'operador'),
        new OA\Property(property: 'sujeto_id', type: 'integer', example: 5),
        new OA\Property(property: 'tipo', type: 'string', enum: ['selfie', 'cedula_anverso', 'cedula_reverso'], example: 'cedula_anverso'),
        new OA\Property(property: 'estado', type: 'string', enum: ['en_revision', 'aprobado', 'rechazado', 'vencido', 'anulado', 'archivado'], example: 'en_revision'),
        new OA\Property(property: 'version', description: 'El estado como versión (ADR 0073): `pendiente_verificacion` es `en_revision`.', type: 'string', enum: ['pendiente_verificacion', 'aprobado', 'rechazado', 'vencido', 'anulado', 'archivado'], example: 'pendiente_verificacion'),
        new OA\Property(property: 'pagina', type: 'integer', example: 1),
        new OA\Property(property: 'es_reemplazo', description: 'Pide reemplazar a la versión vigente `reemplaza_a_id`, que sigue valiendo hasta que se apruebe.', type: 'boolean'),
        new OA\Property(property: 'reemplaza_a_id', type: 'integer', nullable: true),
        new OA\Property(property: 'subido_por', description: 'Quién la subió: `usuario` (la app) u `oficina` (el panel).', type: 'string', enum: ['usuario', 'oficina'], example: 'usuario'),
        new OA\Property(property: 'verificado_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'vence_en', type: 'string', format: 'date', nullable: true),
        new OA\Property(property: 'motivo_rechazo', type: 'string', nullable: true),
        new OA\Property(property: 'nombre_original', type: 'string', nullable: true),
        new OA\Property(property: 'bytes', type: 'integer', example: 182044),
        new OA\Property(property: 'subido_en', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
final class DocumentoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sujeto_tipo' => $this->sujeto_tipo->value,
            'sujeto_id' => $this->sujeto_id,
            'tipo' => $this->tipo->value,
            'estado' => $this->estado->value,
            'version' => $this->estado->version(),
            'pagina' => $this->pagina,
            'es_reemplazo' => $this->reemplaza_a_id !== null,
            'reemplaza_a_id' => $this->reemplaza_a_id,
            'subido_por' => $this->origen_subida,
            'verificado_en' => $this->revisado_en?->toIso8601String(),
            'vence_en' => $this->vence_en?->toDateString(),
            'motivo_rechazo' => $this->motivo_rechazo,
            'nombre_original' => $this->nombre_original,
            'bytes' => $this->bytes,
            'subido_en' => $this->created_at->toIso8601String(),
        ];
    }
}
