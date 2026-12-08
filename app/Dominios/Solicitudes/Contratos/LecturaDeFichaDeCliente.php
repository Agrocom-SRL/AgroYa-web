<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Lo mínimo de la ficha de un cliente que otros módulos necesitan para mostrar y avisar (la cola de documentos de
 * `Proveedores`, que también guarda la verificación de identidad del cliente): su nombre, su cuenta y su estado.
 */
interface LecturaDeFichaDeCliente
{
    /** @return array{nombre: string, usuario_id: int, estado: string}|null `null` si el cliente no existe. */
    public function de(int $clienteId): ?array;
}
