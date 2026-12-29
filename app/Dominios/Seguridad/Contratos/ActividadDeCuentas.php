<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Support\Carbon;

/** Cuándo hizo algo por última vez una cuenta de app (ADR 0111). */
interface ActividadDeCuentas
{
    /** @return array{ultima: ?Carbon, creada: Carbon}|null */
    public function de(int $usuarioId): ?array;

    /** @return list<int> las que no se miden: de revisión de las tiendas (ADR 0097), eliminadas o anonimizadas. */
    public function idsSinIndicador(): array;
}
