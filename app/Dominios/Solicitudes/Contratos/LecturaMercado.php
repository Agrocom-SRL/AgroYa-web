<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Las solicitudes abiertas que ven los operadores en el mapa (`negociacion-contrato.md`
 * §8). Solo lo que una solicitud muestra antes de ofertar: nunca nombre,
 * teléfono, documento ni dirección del cliente (§3.4).
 */
interface LecturaMercado
{
    /**
     * Solicitudes `abierta` o `con_ofertas` de clientes sin sanción (ADR 0058) que cumplen los filtros de contenido
     * (hectáreas, precio, fecha, cultivo, categoría de cultivo, tipo y urgencia). El encuadre
     * lo resuelve quien llama, porque depende del centro de los lotes.
     *
     * @param  array{hectareas_min?: ?string, hectareas_max?: ?string, precio_ha_min?: ?string, precio_ha_max?: ?string, fecha_hasta?: ?string, cultivo?: ?string, categoria_cultivo?: ?string, tipo_aplicacion?: ?string, urgente?: ?string, excluir_cliente_usuario_id?: ?int}  $filtros
     * @return list<DatosSolicitudAbierta>
     */
    public function abiertas(array $filtros): array;

    /**
     * Una solicitud del mercado con su detalle previo a ofertar; `null` si no está `abierta` ni `con_ofertas`, o si su cliente
     * está sancionado y no se pide `$deSancionado` (quien ya negocia en ella).
     */
    public function abierta(int $solicitudId, bool $deSancionado = false): ?DatosSolicitudAbierta;
}
