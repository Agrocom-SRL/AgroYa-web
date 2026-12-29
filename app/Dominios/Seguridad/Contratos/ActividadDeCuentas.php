<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Support\Carbon;

/** Cuándo hizo algo por última vez una cuenta de app (ADR 0111). */
interface ActividadDeCuentas
{
    /** @return array{ultima: ?Carbon, creada: Carbon}|null */
    public function de(int $usuarioId): ?array;

    /** @return list<int> cuentas de revisión de las tiendas (ADR 0097). */
    public function idsDeRevision(): array;
}
