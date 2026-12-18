<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Resources;

use App\Dominios\Soporte\Infraestructura\Eloquent\AdjuntoDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\MensajeDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/** @mixin Ticket */
#[OA\Schema(
    schema: 'TicketDeSoporte',
    title: 'Ticket de soporte',
    description: 'Un ticket que la persona le escribe a soporte (ADR 0057): consulta, problema técnico, queja o sugerencia. `reclamo` solo aparece en tickets antiguos: un ticket nuevo ya no lo acepta y el reclamo sobre un trabajo se abre desde el trabajo. '
        .'`mensajes` y `capturas` solo viajan en el detalle y en las respuestas que lo devuelven; la lista trae el resumen. Las capturas se piden con el token de la cuenta en `url`, `url_miniatura` o `url_media`.',
    required: ['id', 'categoria', 'asunto', 'detalle', 'app', 'estado', 'creado_en', 'actualizado_en'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 14),
        new OA\Property(property: 'categoria', type: 'string', enum: ['reclamo', 'queja', 'sugerencia', 'consulta', 'problema_tecnico']),
        new OA\Property(property: 'asunto', type: 'string', example: 'No me carga el mapa'),
        new OA\Property(property: 'detalle', type: 'string', example: 'Desde ayer el mapa se queda en blanco al abrir la pantalla de solicitudes.'),
        new OA\Property(property: 'app', type: 'string', enum: ['cliente', 'operador']),
        new OA\Property(property: 'version_app', type: 'string', nullable: true, example: '1.4.2'),
        new OA\Property(property: 'solicitud_id', description: 'El servicio propio del que habla el ticket, si lo indicó.', type: 'integer', nullable: true, example: 31),
        new OA\Property(property: 'estado', description: '`abierto` (sin atender), `en_atencion`, `respondido` (soporte respondió y espera tu respuesta) o `cerrado`.', type: 'string', enum: ['abierto', 'en_atencion', 'respondido', 'cerrado']),
        new OA\Property(property: 'creado_en', type: 'string', format: 'date-time'),
        new OA\Property(property: 'actualizado_en', description: 'Última actividad en el hilo.', type: 'string', format: 'date-time'),
        new OA\Property(property: 'cerrado_en', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'cerrado_por', description: 'Quién lo cerró: `cliente`, `proveedor`, `soporte` o `sistema` (cierre automático).', type: 'string', nullable: true, enum: ['cliente', 'proveedor', 'soporte', 'sistema']),
        new OA\Property(property: 'reabrible_hasta', description: 'Hasta cuándo puedes reabrirlo tú; nulo si no está cerrado.', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'capturas', description: 'Capturas del ticket original.', type: 'array', items: new OA\Items(ref: '#/components/schemas/CapturaDeTicket')),
        new OA\Property(
            property: 'mensajes',
            description: 'El hilo, del más viejo al más nuevo, sin contar el detalle original.',
            type: 'array',
            items: new OA\Items(
                required: ['id', 'autor', 'texto', 'creado_en'],
                properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'autor', description: '`soporte` o tu lado (`cliente` o `proveedor`).', type: 'string', enum: ['cliente', 'proveedor', 'soporte']),
                    new OA\Property(property: 'texto', type: 'string'),
                    new OA\Property(property: 'capturas', type: 'array', items: new OA\Items(ref: '#/components/schemas/CapturaDeTicket')),
                    new OA\Property(property: 'creado_en', type: 'string', format: 'date-time'),
                ],
                type: 'object',
            ),
        ),
    ],
    type: 'object',
)]
#[OA\Schema(
    schema: 'CapturaDeTicket',
    title: 'Captura de un ticket',
    required: ['id', 'mime', 'peso', 'url', 'url_miniatura', 'url_media'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 3),
        new OA\Property(property: 'mime', type: 'string', example: 'image/jpeg'),
        new OA\Property(property: 'peso', description: 'Bytes.', type: 'integer', example: 120400),
        new OA\Property(property: 'url', description: 'El original; pídelo con tu token (disco privado).', type: 'string', example: '/api/soporte/adjuntos/3/archivo'),
        new OA\Property(property: 'url_miniatura', type: 'string', example: '/api/soporte/adjuntos/3/archivo?variante=miniatura'),
        new OA\Property(property: 'url_media', type: 'string', example: '/api/soporte/adjuntos/3/archivo?variante=media'),
    ],
    type: 'object',
)]
final class TicketResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $porMensaje = $this->resource->relationLoaded('adjuntos')
            ? $this->adjuntos->groupBy(fn (AdjuntoDeTicket $adjunto): int => (int) $adjunto->mensaje_id)
            : collect();

        return [
            'id' => $this->id,
            'categoria' => $this->categoria->value,
            'asunto' => $this->asunto,
            'detalle' => $this->detalle,
            'app' => $this->app,
            'version_app' => $this->version_app,
            'solicitud_id' => $this->solicitud_id,
            'estado' => $this->estado->value,
            'creado_en' => $this->created_at?->toIso8601String(),
            'actualizado_en' => $this->ultima_actividad_en->toIso8601String(),
            'cerrado_en' => $this->cerrado_en?->toIso8601String(),
            'cerrado_por' => $this->cerrado_por_rol,
            'reabrible_hasta' => $this->cerrado_en?->copy()->addDays(max(1, (int) config('soporte.reabrir_dias', 14)))->toIso8601String(),
            'capturas' => $this->whenLoaded('adjuntos', fn () => self::capturas($porMensaje->get(0, collect()))),
            'mensajes' => $this->whenLoaded('mensajes', fn () => $this->mensajes->map(fn (MensajeDeTicket $mensaje): array => [
                'id' => $mensaje->id,
                'autor' => $mensaje->autor_rol,
                'texto' => $mensaje->texto,
                'capturas' => self::capturas($porMensaje->get($mensaje->id, collect())),
                'creado_en' => $mensaje->created_at->toIso8601String(),
            ])->all()),
        ];
    }

    /**
     * @param  iterable<AdjuntoDeTicket>  $adjuntos
     * @return list<array<string, mixed>>
     */
    private static function capturas(iterable $adjuntos): array
    {
        $capturas = [];

        foreach ($adjuntos as $adjunto) {
            $capturas[] = [
                'id' => $adjunto->id,
                'mime' => $adjunto->mime,
                'peso' => $adjunto->peso,
                'url' => "/api/soporte/adjuntos/{$adjunto->id}/archivo",
                'url_miniatura' => "/api/soporte/adjuntos/{$adjunto->id}/archivo?variante=miniatura",
                'url_media' => "/api/soporte/adjuntos/{$adjunto->id}/archivo?variante=media",
            ];
        }

        return $capturas;
    }
}
