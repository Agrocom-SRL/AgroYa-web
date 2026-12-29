<?php

namespace App\Dominios\Indicadores\Contratos;

/** Lo que espera una decisión en las otras dos pestañas; lo implementa Calificaciones. */
interface PendientesDeModeracion
{
    public function porModerar(): int;

    /** Penalizaciones provisionales sin resolver más restricciones propuestas. */
    public function porResolver(): int;
}
