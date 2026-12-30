<?php

namespace App\Dominios\Indicadores\Contratos;

use DateTimeInterface;

/** Cada módulo aporta sus hechos confirmados. Se registra con la etiqueta `indicadores.hechos`. */
interface FuenteDeHechos
{
    /** @return list<HechoDeRiesgo> */
    public function hechos(SujetoDelIndicador $sujeto, DateTimeInterface $desde): array;
}
