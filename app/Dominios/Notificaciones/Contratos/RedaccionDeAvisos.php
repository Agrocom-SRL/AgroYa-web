<?php

namespace App\Dominios\Notificaciones\Contratos;

/**
 * Quita el nombre de una cuenta eliminada de los avisos ya entregados a otros y de su copia en la bitácora (ADR 0047,
 * punto 6). Cada módulo dice qué registros son de la cuenta; se redacta por clase de aviso, id y clave conocida, nunca
 * buscando el texto. Es repetible.
 */
interface RedaccionDeAvisos
{
    /** @param  list<int>  $ids  registros de la cuenta de ese recurso (`cliente`, `proveedor`, `ticket`…). */
    public function delRecurso(string $recurso, array $ids): void;

    /** @param  list<int>  $ids  solicitudes adjudicadas a la cuenta: los avisos que nombran a su proveedor. */
    public function delProveedorAdjudicado(array $ids): void;

    /** @param  list<int>  $ids  ofertas de la cuenta: el aviso de cada una la nombra. */
    public function deOfertas(array $ids): void;
}
