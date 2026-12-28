<?php

namespace App\Dominios\Flota\Aplicacion;

use Illuminate\Support\Facades\DB;

/**
 * Si un dron tiene las fotos que se le piden (ADR 0091): al menos una foto `aprobada`, sin tipo ni
 * etiqueta; el proveedor elige qué fotos sube. Una foto en revisión o rechazada no cuenta: lo que el cliente ve al
 * comparar ofertas son solo las aprobadas. Que falten no impide aprobarlo (ADR 0103): se avisa y queda en el historial.
 */
final class FotosObligatorias
{
    /** Fotos aprobadas que se le piden a un dron. */
    public const int MINIMO = 1;

    public function completas(int $dronId): bool
    {
        return DB::table('flo_dron_fotos')
            ->where('dron_id', $dronId)
            ->where('estado', 'aprobada')
            ->whereNull('deleted_at')
            ->count() >= self::MINIMO;
    }
}
