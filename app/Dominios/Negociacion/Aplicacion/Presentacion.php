<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;

/** Arma las formas de respuesta de la negociación (las que documenta el OpenAPI). */
final class Presentacion
{
    /** @return array<string, mixed> */
    public static function oferta(Oferta $oferta): array
    {
        return [
            'id' => $oferta->id,
            'uuid_cliente' => $oferta->uuid_cliente,
            'solicitud_id' => $oferta->solicitud_id,
            'proveedor_id' => $oferta->proveedor_id,
            'equipo_id' => $oferta->equipo_id,
            'numero' => $oferta->numero,
            'autor' => $oferta->autor,
            'tipo' => $oferta->tipo,
            'precio_ha' => $oferta->precio_ha,
            'monto_estimado' => $oferta->monto_estimado,
            'estado' => $oferta->estado->value,
            'es_definitiva' => $oferta->es_definitiva,
            'nota' => $oferta->nota,
            'justificacion_precio' => $oferta->justificacion_precio,
            'oferta_anterior_id' => $oferta->oferta_anterior_id,
            'distancia_km' => $oferta->distancia_km,
            'vence_en' => $oferta->vence_en->toIso8601String(),
            'respondida_en' => $oferta->respondida_en?->toIso8601String(),
            'creada_en' => $oferta->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function mensaje(Mensaje $mensaje, int $usuarioId): array
    {
        return [
            'id' => $mensaje->id,
            'uuid_cliente' => $mensaje->uuid_cliente,
            'solicitud_id' => $mensaje->solicitud_id,
            'autor_rol' => $mensaje->autor_rol,
            'propio' => $mensaje->autor_usuario_id !== null && $mensaje->autor_usuario_id === $usuarioId,
            'tipo' => $mensaje->tipo,
            'evento' => $mensaje->evento,
            'texto' => $mensaje->texto,
            'url' => $mensaje->tipo === 'foto' ? "/api/mensajes/{$mensaje->id}/archivo" : null,
            'url_miniatura' => $mensaje->tipo === 'foto' ? "/api/mensajes/{$mensaje->id}/archivo?variante=miniatura" : null,
            'url_media' => $mensaje->tipo === 'foto' ? "/api/mensajes/{$mensaje->id}/archivo?variante=media" : null,
            'bytes' => $mensaje->bytes,
            'leido_en' => $mensaje->leido_en?->toIso8601String(),
            'creado_en' => $mensaje->created_at->toIso8601String(),
        ];
    }
}
