<?php

namespace App\Dominios\Indicadores\Contratos;

/** Lo que la página de una cuenta muestra de sus calificaciones y penalizaciones; lo implementa Calificaciones. */
interface HistorialDeCuenta
{
    /** @return list<array{fecha: \DateTimeInterface, estrellas: int, estado: string, solicitud_id: int}> las últimas recibidas. */
    public function calificaciones(SujetoDelIndicador $sujeto): array;

    /** @return list<array{fecha: \DateTimeInterface, motivo: ?string, puntos: int, estado: string, solicitud_id: int}> las últimas. */
    public function penalizaciones(SujetoDelIndicador $sujeto): array;
}
