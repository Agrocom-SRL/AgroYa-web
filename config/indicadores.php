<?php

/*
 * Indicador de color de clientes y operadores (ADR 0111). Solo informa: nada de esto suspende, limita ni avisa.
 * Posición entera: -100 rojo pleno, 0 verde, +100 blanco.
 */
return [
    // Ventana de los hechos de riesgo, en días.
    'ventana_dias' => 180,

    // La misma contraparte cuenta como mucho una vez cada tantos días.
    'dias_por_contraparte' => 90,

    // Puntos por hecho confirmado. Las rescisiones firmes usan sus propios puntos (ADR 0058).
    'pesos' => [
        'reclamo_en_contra' => 3,
        'reclamo_parcial' => 1,
        'reporte_confirmado' => 2,
    ],

    // El promedio de estrellas pesa solo con estos mínimos, de al menos tantas personas distintas.
    'calificaciones_minimas' => 5,
    'personas_minimas' => 3,

    // Promedio por debajo de la clave => puntos (se toma el corte más bajo que alcance).
    'cortes_de_promedio' => ['3.5' => 2, '3.0' => 3, '2.5' => 5, '2.0' => 7],

    // Puntos => posición; entre dos anclas se interpola. Desde la última, -100.
    'anclas' => [0 => 0, 1 => -10, 2 => -25, 4 => -50, 7 => -75, 10 => -100],

    // Nivel de riesgo: se aplica el primero cuya posición máxima no se supere.
    'niveles_de_riesgo' => ['bloquear' => -75, 'observacion' => -50, 'atencion' => -25, 'leve' => -1],

    // Inactividad, en días sin hacer nada: hasta `activo` verde, hasta `poco_uso` lechuga, hasta `uso_escaso` pistacho.
    'dias' => ['activo' => 30, 'poco_uso' => 90, 'uso_escaso' => 365],

    // Desde cuántos días sin actividad la oficina puede eliminar una cuenta (ADR 0116). No depende de los tramos de color.
    'dias_para_eliminar' => 365,

    // Quien se registró y todavía no hizo nada: tantos días en lechuga claro, después blanco.
    'dias_de_gracia_al_registrarse' => 30,
    'posicion_recien_registrado' => 15,
];
