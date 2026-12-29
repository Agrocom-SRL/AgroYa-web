<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Resources;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecContactoReferencia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/** @mixin SecContactoReferencia */
#[OA\Schema(
    schema: 'ContactoDeReferencia',
    title: 'Contacto de referencia propio',
    required: ['id', 'nombre', 'telefono'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 7),
        new OA\Property(property: 'nombre', type: 'string', example: 'Rosa Condori'),
        new OA\Property(property: 'telefono', description: 'En E.164.', type: 'string', example: '+59176543210'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ContactoDeLaOtraParte',
    title: 'Contacto de referencia de la otra parte',
    description: 'Solo viaja después de adjudicar (ADR 0109).',
    required: ['nombre', 'telefono'],
    properties: [
        new OA\Property(property: 'nombre', type: 'string'),
        new OA\Property(property: 'telefono', type: 'string'),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'ContactoDeReferenciaEntrada',
    required: ['nombre', 'telefono'],
    properties: [
        new OA\Property(property: 'nombre', type: 'string', maxLength: 150, example: 'Rosa Condori'),
        new OA\Property(property: 'telefono', description: 'E.164 o celular de Bolivia; se guarda en E.164.', type: 'string', maxLength: 30, example: '76543210'),
    ],
    type: 'object',
)]
final class ContactoDeReferenciaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'nombre' => $this->nombre, 'telefono' => $this->telefono];
    }
}
