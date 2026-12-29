<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;

/**
 * Limpia las verificaciones de teléfono que ya no sirven (ADR 0071): pasado `retencion_horas` desde que vencieron (o desde
 * que venció su token), se anulan el teléfono, el correo y los hashes y se las da de baja. El modelo no admite borrado físico (invariante
 * 8), así que la fila queda sin ningún dato personal. Idempotente.
 */
final class LimpiarVerificacionesDeTelefono
{
    /** @return int cuántas verificaciones se limpiaron. */
    public function ejecutar(): int
    {
        $limite = now()->subHours((int) config('verificacion.celular.retencion_horas', 24));

        return SecVerificacionDeTelefono::query()
            ->where('vence_en', '<', $limite)
            ->where(fn ($consulta) => $consulta->whereNull('token_vence_en')->orWhere('token_vence_en', '<', $limite))
            ->update(['telefono' => null, 'correo' => null, 'codigo_hash' => '', 'token_hash' => null, 'deleted_at' => now()]);
    }
}
