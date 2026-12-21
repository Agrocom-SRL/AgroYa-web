<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Lo mínimo de la ficha de un proveedor o un operador que otro módulo necesita para mostrar y avisar (`Verificacion`,
 * que resuelve a quién avisarle cuando sube o revisa un documento, y lo etiqueta en la cola del panel), en el mismo
 * espíritu que `Solicitudes\Contratos\LecturaDeFichaDeCliente` para el cliente. Promovida en la F-A del ADR 0100:
 * antes, `Proveedores\Aplicacion\ResolverSujeto` leía `Proveedor` y `Operador` directo porque los documentos eran
 * de este módulo; ahora que son de `Verificacion`, ese módulo pide esto por contrato.
 */
interface FichaDeSujetoProveedor
{
    /**
     * @param  string  $sujetoTipo  `proveedor` u `operador`.
     * @return array{proveedor_id: int, nombre: string, usuario_id: int|null, usuarios_a_avisar: list<int>, estado: string, motivo_estado: ?string, verificada_por_oficina: bool, en_espera: bool}|null `null` si no existe.
     *
     * `motivo_estado` y `verificada_por_oficina` se agregaron en la F-C del ADR 0100: `GET /api/verificacion`
     * los necesita para responder la misma forma que ya usa el cliente (`motivo_rechazo`, `verificada_por_oficina`).
     * El titular de un proveedor no tiene columna de verificación por oficina (`prv_proveedores`): siempre `false`.
     */
    public function de(string $sujetoTipo, int $sujetoId): ?array;
}
