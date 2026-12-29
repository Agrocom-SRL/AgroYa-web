<?php

/*
|--------------------------------------------------------------------------
| Tickets de soporte (ADR 0057)
|--------------------------------------------------------------------------
|
| Parámetros de la política de soporte (`docs/politicas/soporte.md`): longitudes,
| tope de tickets abiertos por cuenta y los plazos para reabrir y para el cierre
| automático. Los límites de las capturas adjuntas viven con los demás medios
| (`config/medios.php`, categoría `soporte_ticket`). No hay secretos.
|
*/

return [
    /* Longitud máxima del asunto de un ticket. */
    'asunto_max' => (int) env('SOPORTE_ASUNTO_MAX', 120),

    /* Longitud mínima y máxima del detalle de un ticket y de cada mensaje. */
    'texto_min' => (int) env('SOPORTE_TEXTO_MIN', 10),
    'texto_max' => (int) env('SOPORTE_TEXTO_MAX', 2000),

    /* Tickets no cerrados que una cuenta puede tener a la vez (contra el abuso). */
    'abiertos_max' => (int) env('SOPORTE_ABIERTOS_MAX', 5),

    /* Días, desde que se cerró, durante los que la propia persona puede reabrir su ticket. Soporte puede siempre. */
    'reabrir_dias' => (int) env('SOPORTE_REABRIR_DIAS', 14),

    /* Días sin respuesta de la persona tras una respuesta de soporte, pasados los cuales el ticket se cierra solo. */
    'autocierre_dias' => (int) env('SOPORTE_AUTOCIERRE_DIAS', 7),

    /* Tickets que una cuenta puede enviar por hora (límite de la ruta). */
    'envios_por_hora' => (int) env('SOPORTE_ENVIOS_POR_HORA', 10),

    /* Formulario público (ADR 0112): tope GLOBAL de tickets web, además de los límites por IP y por contacto. */
    'web_por_hora' => (int) env('SOPORTE_WEB_POR_HORA', 30),
    'web_por_dia' => (int) env('SOPORTE_WEB_POR_DIA', 300),

    /* Meses tras cerrar un ticket web sin cuenta, pasados los cuales se borran nombre, contacto y mensajes (ADR 0112). */
    'web_borrar_datos_meses' => (int) env('SOPORTE_WEB_BORRAR_DATOS_MESES', 12),
];
