<?php

/*
 * Verificación y documentos de cuentas (ADR 0032 y 0046): verificación de identidad,
 * documentos de operadores y drones, cola de revisión en el panel de administración.
 */
return [
    'documentos' => [
        'cola_titulo' => 'Documentos',
        'cola_subtitulo' => 'Documentos de verificación de clientes, operadores y drones por revisar.',
        'tab_todos' => 'Todos · :count',
        'tab_clientes' => 'Clientes · :count',
        'tab_operadores' => 'Operadores · :count',
        'tabs_aria' => 'Filtrar documentos por tipo de cuenta',
        'tipo_cuenta' => [
            'cliente' => 'Cliente',
            'operador' => 'Operador',
            'dron' => 'Dron',
        ],
        'dron_de' => 'Dron de :operador',
    ],
];
