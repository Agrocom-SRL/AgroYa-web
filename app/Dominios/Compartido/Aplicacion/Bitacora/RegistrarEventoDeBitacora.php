<?php

namespace App\Dominios\Compartido\Aplicacion\Bitacora;

use App\Dominios\Compartido\Aplicacion\Medios\RegistrarAccesoAMedio;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Compartido\Infraestructura\Eloquent\Bitacora;
use Illuminate\Support\Facades\DB;

/**
 * Deja en la bitácora un hecho que no es una mutación de un modelo y que por eso el observer no ve: una lectura del chat
 * por el personal o una purga por retención (ADR 0047, enmienda del 2026-12-09). Igual que
 * {@see RegistrarAccesoAMedio}: quién, cuándo, qué registro y un detalle sin
 * contenido (ids, conteos, motivo). Nunca el texto ni el nombre de un archivo.
 */
final class RegistrarEventoDeBitacora
{
    /** @param  array<string, int|string|null>  $detalle */
    public function ejecutar(?int $usuarioId, string $tabla, int $registroId, AccionBitacora $accion, array $detalle): void
    {
        Bitacora::query()->create([
            'usuario_id' => $usuarioId,
            'tabla' => $tabla,
            'registro_id' => $registroId,
            'accion' => $accion,
            'antes' => null,
            'despues' => $detalle,
            'zona_horaria' => $usuarioId === null ? null : DB::table('sec_usuario_preferencias')->where('usuario_id', $usuarioId)->value('zona_horaria'),
        ]);
    }
}
