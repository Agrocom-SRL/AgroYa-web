<?php

namespace App\Dominios\Metricas\Contratos;

use DateTimeInterface;

/** Actividad de cada operador entre dos instantes (ambos incluidos), ya agregada en la base: una consulta por cifra. */
interface LecturaActividadDeOperadores
{
    /** @return array<int, int> proveedor_id => avisos de nueva solicitud, por la fecha del aviso */
    public function avisos(DateTimeInterface $desde, DateTimeInterface $hasta): array;

    /** @return array<int, int> proveedor_id => ofertas y contraofertas enviadas por el operador, por la fecha de envío */
    public function ofertas(DateTimeInterface $desde, DateTimeInterface $hasta): array;

    /**
     * Trabajos adjudicados, por la fecha de adjudicación; cuentan también los rescindidos o cancelados después.
     *
     * @return array<int, array{trabajos: int, hectareas: numeric-string}> por proveedor_id, con las hectáreas solicitadas en decimal exacto (4 decimales)
     */
    public function adjudicados(DateTimeInterface $desde, DateTimeInterface $hasta): array;
}
