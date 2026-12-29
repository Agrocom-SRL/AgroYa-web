<?php

namespace App\Dominios\Indicadores\Contratos;

use DateTimeInterface;

/**
 * Lo que la persona hizo de verdad en cada módulo (solicitud, oferta, propiedad, dron, documento o mensaje), para no
 * tratar como «nunca hizo nada» a quien lo hizo el día de su registro. Etiqueta `indicadores.acciones`.
 */
interface FuenteDeAcciones
{
    public function ultimaAccion(SujetoDelIndicador $sujeto): ?DateTimeInterface;
}
