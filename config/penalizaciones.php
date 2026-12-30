<?php

/*
|--------------------------------------------------------------------------
| Rescisión escalonada, cumplimiento y reincidencia (ADR 0058)
|--------------------------------------------------------------------------
|
| Los umbrales que decide el dueño. El servidor calcula todo con estos valores:
| las apps muestran lo que el servidor entrega y no replican ninguna regla.
|
*/

return [
    /** Zona horaria en que se leen las fechas del rango de inicio (días de Bolivia). */
    'zona_horaria' => env('PENALIZACIONES_ZONA_HORARIA', 'America/La_Paz'),

    /** Horas desde la adjudicación en que rescindir no cuesta nada (tramo `gracia`). */
    'gracia_horas' => (int) env('PENALIZACIONES_GRACIA_HORAS', 2),

    /** Con esta cantidad de horas o menos para `inicio_desde` (o con el rango ya abierto) el tramo es `cercana`. */
    'cercana_horas' => (int) env('PENALIZACIONES_CERCANA_HORAS', 72),

    /** Plazos de respuesta, en horas. */
    'reprogramacion_horas' => (int) env('PENALIZACIONES_REPROGRAMACION_HORAS', 48),
    'rescision_mutua_horas' => (int) env('PENALIZACIONES_MUTUA_HORAS', 48),
    'evidencia_horas' => (int) env('PENALIZACIONES_EVIDENCIA_HORAS', 72),

    /** Días que tiene quien fue restringido para apelar. */
    'apelacion_dias' => (int) env('PENALIZACIONES_APELACION_DIAS', 7),

    /** Cumplimiento: trabajos terminados sobre los últimos trabajos cerrados; visible desde el mínimo. */
    'cumplimiento' => [
        'ventana_trabajos' => 20,
        'minimo_trabajos' => 5,
    ],

    /**
     * Reincidencia: puntos firmes en la ventana, por cuenta. Cada corte es el mínimo de puntos del nivel.
     * `prioridad_baja` solo marca la insignia de cumplimiento bajo (ADR 0113: no cambia avisos ni orden). La suspensión la
     * propone el sistema y la confirma un administrador (no es automática).
     */
    'reincidencia' => [
        'dias' => 90,
        'aviso' => 1,
        'prioridad_baja' => 3,
        'suspension' => 6,
        'revision' => 9,
        'suspension_dias' => 14,
        'segunda_suspension_dias' => 180,
    ],
];
