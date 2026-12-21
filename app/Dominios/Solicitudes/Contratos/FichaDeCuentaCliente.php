<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Si la cuenta autenticada es un cliente y, de serlo, lo mínimo de su ficha que `Verificacion` necesita para
 * resolver su sujeto de verificación y responder su estado (ADR 0100, F-C): su `cliente_id` (nunca el que
 * mandaría la app, invariante 5 de CLAUDE.md), el estado de aprobación y el motivo de rechazo, y si la oficina
 * la verificó en persona. Promovida en la F-C del ADR 0100 desde lo que ya resolvía `Aplicacion\ClienteDeLaCuenta`
 * (que sigue siendo el ancla de todo lo demás del cliente: terrenos, solicitudes, contactos — `Verificacion` no la
 * importa, solo este contrato).
 */
interface FichaDeCuentaCliente
{
    /**
     * `motivo_estado` es el dato crudo de la ficha (igual que `Proveedores\Contratos\FichaDeSujetoProveedor`):
     * quien arma la respuesta de la API decide cuándo mostrarlo como `motivo_rechazo` (solo con la cuenta rechazada).
     *
     * @return array{cliente_id: int, estado: string, motivo_estado: ?string, verificada_por_oficina: bool}|null `null` si la cuenta no tiene ficha de cliente.
     */
    public function propia(int $usuarioId): ?array;
}
