<?php

namespace App\Dominios\Solicitudes\Contratos;

/** Los trabajos que una parte terminó, para su cumplimiento (ADR 0058). */
interface LecturaTrabajosTerminados
{
    /**
     * Las fechas de cierre (`finalizada_en`, ISO 8601) de los últimos trabajos terminados de la parte, de la más nueva a la más vieja.
     *
     * @param  string  $parte  `cliente` (por id de cliente) o `proveedor` (por id de proveedor).
     * @return list<string>
     */
    public function fechasDeCierre(string $parte, int $id, int $limite): array;
}
