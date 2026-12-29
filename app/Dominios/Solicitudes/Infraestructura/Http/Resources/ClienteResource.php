<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Resources;

use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/** @mixin Cliente */
#[OA\Schema(
    schema: 'Cliente',
    title: 'Cliente',
    description: 'Quien solicita el servicio de fumigación y califica al proveedor (especificación §4.1).',
    required: ['id', 'tipo', 'razon_social', 'estado'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 4),
        new OA\Property(property: 'tipo', type: 'string', enum: ['persona', 'empresa'], example: 'empresa'),
        new OA\Property(property: 'razon_social', type: 'string', example: 'Agropecuaria San Rafael SRL'),
        new OA\Property(property: 'empresa', description: 'Dato de referencia opcional que la persona declaró al registrarse o en «Mis datos» (ADR 0096); no es una organización formal ni se fusiona con otras. `null` si no la declaró.', type: 'string', nullable: true, example: 'Agropecuaria Los Andes'),
        new OA\Property(property: 'documento_fiscal', type: 'string', nullable: true, example: '1029384027'),
        new OA\Property(property: 'telefono', type: 'string', nullable: true, example: '+591 76543210'),
        new OA\Property(property: 'estado', description: 'Ciclo de aprobación (ADR 0046): nace `pendiente`; solo `aprobado` publica y negocia.', type: 'string', enum: ['pendiente', 'aprobado', 'suspendido', 'rechazado', 'baja'], example: 'aprobado'),
        new OA\Property(property: 'calificacion_promedio', description: 'Decimal exacto en string (0 a 5).', type: 'string', example: '0.00'),
        new OA\Property(property: 'calificaciones_conteo', type: 'integer', example: 0),
        new OA\Property(property: 'publicacion_limitada', description: 'Obsoleto desde el ADR 0113: siempre falso, la calificación ya no limita la publicación.', type: 'boolean', example: false),
        new OA\Property(property: 'contactos', description: 'Contactos de referencia vigentes, el principal primero. Una empresa tiene al menos uno.', type: 'array', items: new OA\Items(ref: '#/components/schemas/ClienteContacto')),
        new OA\Property(property: 'aviso_calificacion', description: 'Verdadero si el promedio bajó del umbral y hay un aviso vigente.', type: 'boolean', example: false),
    ],
    type: 'object',
)]
final class ClienteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo->value,
            'razon_social' => $this->razon_social,
            'empresa' => $this->empresa,
            'documento_fiscal' => $this->documento_fiscal,
            'telefono' => $this->telefono,
            'estado' => $this->estado->value,
            'calificacion_promedio' => $this->calificacion_promedio,
            'calificaciones_conteo' => $this->calificaciones_conteo,
            // Obsoleto (ADR 0113): se conserva en el contrato con su valor neutro.
            'publicacion_limitada' => false,
            'aviso_calificacion' => $this->aviso_calificacion_en !== null,
            'contactos' => $this->whenLoaded('contactos', fn () => ClienteContactoResource::collection($this->contactos)),
        ];
    }
}
