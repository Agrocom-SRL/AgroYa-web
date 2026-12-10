<?php

/*
|--------------------------------------------------------------------------
| Moderación del chat (ADR 0047, puntos 15 a 17)
|--------------------------------------------------------------------------
|
| Cuánto del chat puede leer soporte al atender un reporte: solo lo reportado y su contexto
| cercano, mientras el reporte está abierto. No hay secretos.
|
*/

return [
    /* Mensajes anteriores y posteriores al mensaje reportado que soporte puede leer. */
    'contexto_mensajes' => (int) env('MODERACION_CONTEXTO_MENSAJES', 10),

    /* Últimos mensajes que soporte puede leer cuando se reporta la conversación. */
    'mensajes_conversacion' => (int) env('MODERACION_MENSAJES_CONVERSACION', 50),
];
