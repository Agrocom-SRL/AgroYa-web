<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Resources;

use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * Identidad del operario tal como la necesita la app de campo: lo justo para
 * saludarlo y para saber a qué persona operativa corresponde.
 *
 * `persona_id` viaja como ID pelado (ADR 0003, regla 3): el detalle de la
 * persona pertenece al módulo `Personal` y la app lo resuelve desde su
 * catálogo sincronizado, no anidado acá.
 *
 * @mixin SecUser
 */
#[OA\Schema(
    schema: 'UsuarioCampo',
    title: 'Usuario de campo',
    description: 'Cuenta con la que opera la app de campo.',
    required: ['id', 'name', 'username', 'persona_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 7),
        new OA\Property(property: 'name', description: 'Nombre para mostrar.', type: 'string', example: 'Camila Rojas'),
        new OA\Property(property: 'username', description: 'Identificador de login (nunca un correo); `null` en las cuentas creadas por celular verificado, que no tienen usuario (ADR 0082).', type: 'string', nullable: true, example: 'camila.rojas'),
        new OA\Property(property: 'persona_id', description: 'Persona operativa enlazada (módulo Personal, solo ID).', type: 'integer', example: 3, nullable: true),
        new OA\Property(property: 'telefono', description: 'Celular de la cuenta (E.164); `null` si no tiene. Se agrega o cambia desde el perfil con `POST /api/cuenta/telefono/verificacion/firebase` (ADR 0087, paso 4).', type: 'string', nullable: true, example: '+59171234567'),
        new OA\Property(property: 'correo', description: 'Correo de la cuenta; `null` si no tiene. Se agrega o cambia desde el perfil con `POST /api/cuenta/correo/verificacion` (ADR 0087, paso 4).', type: 'string', nullable: true, example: 'luis@correo.com'),
        new OA\Property(property: 'telefono_verificado', description: 'Si ya se probó la posesión del teléfono con un código (ADR 0046, punto 29). La app ofrece verificarlo (`POST /api/cuenta/telefono/verificacion`) mientras sea `false`. Siempre presente.', type: 'boolean', example: false),
        new OA\Property(property: 'correo_verificado', description: 'Si ya se probó la posesión del correo con un código (ADR 0087). Un correo dado en el registro junto al celular queda sin verificar.', type: 'boolean', example: false),
        new OA\Property(property: 'foto_url', description: 'Foto de perfil de la cuenta: URL firmada y de corta vida (se pide sin token); `null` si no tiene.', type: 'string', nullable: true, example: '/api/personas/7/foto?expires=1764000000&signature=ab12'),
    ],
    type: 'object',
)]
final class UsuarioCampoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            // Contrato vigente hasta A5: el vínculo con el personal anterior, nulo en toda cuenta de app.
            'persona_id' => $this->persona_legada_id,
            'telefono' => $this->telefono,
            'correo' => $this->email,
            'telefono_verificado' => $this->telefono_verificado_en !== null,
            'correo_verificado' => $this->correo_verificado_en !== null,
            'foto_url' => app(FotosDePerfil::class)->urlDe($this->id),
        ];
    }
}
