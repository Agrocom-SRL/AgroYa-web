<?php

/*
|--------------------------------------------------------------------------
| Solicitudes de servicio del marketplace (ADR 0027)
|--------------------------------------------------------------------------
|
| Política de calificación del cliente. El precio por hectárea no se fija acá:
| lo propone el cliente y lo negocia el operador (`config/negociacion.php`).
|
*/

return [
    'calificacion_cliente' => [
        'umbral' => env('SOLICITUDES_CLIENTE_CALIFICACION_UMBRAL', '3.5'),
        'minimo_conteo' => (int) env('SOLICITUDES_CLIENTE_CALIFICACION_MINIMO', 10),
        'plazo_limitacion_dias' => (int) env('SOLICITUDES_CLIENTE_PLAZO_LIMITACION_DIAS', 30),
    ],

    /** Fotos del estado de un terreno que el operador ve antes de ofertar. */
    'fotos_terreno' => [
        'url_minutos' => (int) env('SOLICITUDES_FOTOS_TERRENO_URL_MINUTOS', 15),
    ],

    /*
     * Días que la otra parte sigue viendo los contactos de referencia tras terminar o rescindir el trabajo (ADR 0109).
     * Con un reclamo, se cuentan desde que se resuelve. El teléfono principal no tiene este plazo.
     */
    'contactos_de_referencia' => [
        'visibles_dias' => (int) env('SOLICITUDES_CONTACTOS_REFERENCIA_VISIBLES_DIAS', 30),
    ],

    /*
     * Fotos del avance del trabajo (ADR 0104). El tope por trabajo está en `medios.limites.por_entidad.trabajo_avances`.
     * `agrupar_aviso_minutos`: tras avisar al cliente, las fotos siguientes no vuelven a avisar durante este plazo.
     */
    'avances' => [
        'url_minutos' => (int) env('SOLICITUDES_AVANCES_URL_MINUTOS', 15),
        'agrupar_aviso_minutos' => (int) env('SOLICITUDES_AVANCES_AGRUPAR_AVISO_MINUTOS', 30),
    ],
];
