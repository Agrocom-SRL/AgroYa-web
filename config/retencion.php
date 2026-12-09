<?php

/*
|--------------------------------------------------------------------------
| Retención de datos (ADR 0047, puntos 6 y 9, y enmienda del 2026-12-09)
|--------------------------------------------------------------------------
|
| Cuánto se conserva lo que sobrevive a un servicio o a una cuenta eliminada. Las tareas diarias de
| `routes/console.php` aplican estos plazos; la política de privacidad los declara. No hay secretos.
|
*/

return [
    /*
     * Meses que se conservan el chat de un servicio (mensajes y fotos) y el texto de sus reclamos, contados desde el
     * cierre del servicio: la última de estas fechas: el último cambio de estado, el fin del plazo para abrir un reclamo
     * tras finalizar y el fin del plazo de apelación del último reclamo. Un reclamo abierto la detiene.
     */
    'servicio_meses' => (int) env('RETENCION_SERVICIO_MESES', 12),

    /* Meses que se conserva la constancia de aceptación de los términos y la privacidad de una cuenta eliminada. */
    'aceptaciones_meses' => (int) env('RETENCION_ACEPTACIONES_MESES', 36),
];
