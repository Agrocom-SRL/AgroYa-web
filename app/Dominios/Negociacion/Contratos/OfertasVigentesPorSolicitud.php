<?php

namespace App\Dominios\Negociacion\Contratos;

/** Cuántas ofertas vigentes tiene cada solicitud, para los listados de otros módulos (el del cliente, por ejemplo). */
interface OfertasVigentesPorSolicitud
{
    /**
     * @param  list<int>  $solicitudIds
     * @return array<int, int> solicitud => ofertas en estado `vigente`; las que no tienen ninguna no aparecen
     */
    public function contar(array $solicitudIds): array;
}
