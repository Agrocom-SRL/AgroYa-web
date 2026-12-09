<?php

namespace App\Dominios\Calificaciones\Contratos;

/**
 * Si cada parte todavía puede calificar y hasta cuándo, para que los listados de otros módulos (solicitudes del
 * cliente y servicios del proveedor) no repliquen la regla ni pregunten solicitud por solicitud. Es la misma regla de
 * `GET /api/solicitudes/{id}/calificaciones` (`ConsultarCalificacionesDelServicio`): el plazo de calificación sigue
 * abierto desde `finalizada_en` o `rescindida_en` y aún queda a quién calificar.
 *
 * Cada entrada del resultado es `array{puede_calificar: bool, vence_en: ?string, ya_califico: bool}`; `vence_en` es
 * ISO 8601 y es nulo si la solicitud no se puede calificar; `ya_califico` es verdadero si la parte ya calificó a
 * todos sus sujetos.
 */
interface EstadoDeCalificacionDeLasSolicitudes
{
    /**
     * El cliente califica al proveedor y al operador del equipo.
     *
     * @param  array<int, array{desde: ?string, proveedor_id: ?int, equipo_id: ?int}>  $solicitudes  id => instante desde el que corre el plazo y quién prestó el servicio.
     * @return array<int, array{puede_calificar: bool, vence_en: ?string, ya_califico: bool}>
     */
    public function delCliente(array $solicitudes): array;

    /**
     * El proveedor califica al cliente.
     *
     * @param  array<int, string|null>  $calificableDesde  id => instante desde el que corre el plazo (`null`: no se puede calificar).
     * @return array<int, array{puede_calificar: bool, vence_en: ?string, ya_califico: bool}>
     */
    public function delProveedor(array $calificableDesde): array;
}
