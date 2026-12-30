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
        'accion' => 'Revisa la cuenta y los documentos para aprobarla.',
    ],
    'proveedor_registrado' => [
        'asunto' => 'Nuevo operador registrado: :nombre',
        'que' => ':nombre se registró como operador.',
        'accion' => 'Revisa la cuenta, los documentos y el dron para aprobarla.',
    ],
    'revision' => [
        'accion' => 'Revisa lo enviado y apruébalo o recházalo.',
        'asunto' => [
            'documentos' => 'Documentos por revisar: :nombre',
            'dron' => 'Dron por revisar: :nombre',
            'varios' => 'Por revisar: :nombre',
        ],
        'envio' => ':nombre envió :lista a revisión.',
        'reenvio' => ':nombre reenvió la cuenta a revisión.',
        'documentos' => 'un documento|:count documentos',
        'drones' => 'un dron|:count drones',
        'y' => ' y ',
    ],
    'cambio_de_datos_solicitado' => [
        'asunto' => 'Cambio de datos por revisar: :nombre',
        'que' => ':nombre pidió cambiar sus datos.',
        'accion' => 'Revisa la solicitud y resuélvela.',
    ],
    'ticket_creado' => [
        'asunto' => 'Ticket nuevo #:numero',
        'que' => ':nombre abrió un ticket de soporte.',
        'que_web' => ':nombre escribió desde la página web.',
        'que_web_sin_nombre' => 'Alguien escribió desde la página web.',
        'accion' => 'Atiende el ticket.',
    ],
    'ticket_con_respuesta' => [
        'asunto' => 'Respuesta en el ticket #:numero',
        'que' => ':nombre respondió en su ticket.',
        'accion' => 'Lee la respuesta y contéstale.',
    ],
    'ticket_reabierto' => [
        'asunto' => 'Ticket reabierto #:numero',
        'que' => ':nombre reabrió su ticket de soporte.',
        'accion' => 'Atiende el ticket.',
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
    'eliminacion_fallida' => [
        'asunto' => 'Falló una eliminación de cuenta (n.° :numero)',
        'que' => 'La eliminación de cuenta n.° :numero no se pudo ejecutar. Se reintentará cada día.',
        'accion' => 'Pide a soporte técnico que revise el registro de errores.',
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
