<?php

/* Correos al buzón administrativo (ADR 0110). Nunca llevan documentos, teléfonos ni el texto que escribió la persona. */
return [
    'boton' => 'Abrir en el panel',
    'linea_app' => 'App: :app',
    'linea_cuando' => 'Cuándo: :cuando (hora de Bolivia)',
    'sin_nombre' => 'Una cuenta',
    'app' => ['cliente' => 'AgroYa (cliente)', 'operador' => 'AgroYa Operador'],
    'cliente_registrado' => [
        'asunto' => 'Nuevo cliente registrado: :nombre',
        'que' => ':nombre se registró como cliente.',
        'accion' => 'Revisa su cuenta y sus documentos para aprobarla.',
    ],
    'proveedor_registrado' => [
        'asunto' => 'Nuevo operador registrado: :nombre',
        'que' => ':nombre se registró como operador.',
        'accion' => 'Revisa su cuenta, sus documentos y su dron para aprobarla.',
    ],
    'revision' => [
        'asunto' => 'Documentos por revisar: :nombre',
        'que' => ':nombre envió un documento a revisión.|:nombre envió :count documentos a revisión.',
        'accion' => 'Revisa lo enviado y apruébalo o recházalo.',
    ],
    'cambio_de_datos_solicitado' => [
        'asunto' => 'Cambio de datos por revisar: :nombre',
        'que' => ':nombre pidió cambiar sus datos.',
        'accion' => 'Revisa la solicitud y resuélvela.',
    ],
    'ticket_creado' => [
        'asunto' => 'Ticket nuevo #:numero',
        'que' => ':nombre abrió un ticket de soporte.',
        'accion' => 'Atiende el ticket.',
    ],
    'ticket_con_respuesta' => [
        'asunto' => 'Respuesta en el ticket #:numero',
        'que' => ':nombre respondió en su ticket.',
        'accion' => 'Lee la respuesta y contéstale.',
    ],
    'reclamo_abierto' => [
        'asunto' => 'Reclamo nuevo #:numero',
        'que' => ':nombre abrió un reclamo.',
        'accion' => 'Revisa el reclamo.',
    ],
    'reclamo_con_respuesta' => [
        'asunto' => 'Respuesta en el reclamo #:numero',
        'que' => ':nombre escribió en un reclamo.',
        'accion' => 'Lee la respuesta y sigue el reclamo.',
    ],
    'reclamo_apelado' => [
        'asunto' => 'Reclamo apelado #:numero',
        'que' => ':nombre apeló la resolución de un reclamo.',
        'accion' => 'Vuelve a revisar el reclamo.',
    ],
    'reporte_del_chat_abierto' => [
        'asunto' => 'Nuevo reporte del chat',
        'que' => ':nombre reportó algo del chat.',
        'accion' => 'Modera el reporte.',
    ],
    'calificacion_reportada' => [
        'asunto' => 'Calificación reportada',
        'que' => ':nombre reportó una calificación.',
        'accion' => 'Modera la calificación.',
    ],
    'restriccion_propuesta' => [
        'asunto' => 'Restricción propuesta por revisar',
        'que' => 'Hay una restricción de cuenta propuesta.',
        'accion' => 'Confírmala o descártala.',
    ],
    'evidencia_recibida' => [
        'asunto' => 'Evidencia o apelación recibida',
        'que' => ':nombre envió una evidencia o una apelación.',
        'accion' => 'Revisa lo enviado.',
    ],
];
