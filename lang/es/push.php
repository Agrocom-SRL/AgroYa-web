<?php

/*
 * Texto de los avisos que salen por push (ADR 0059). Corto y genérico a propósito: aparece en la pantalla
 * bloqueada, así que no lleva nombres, precios, teléfonos, ubicación ni motivos; el detalle se ve dentro de la app.
 */

return [
    'titulo' => [
        'nueva_solicitud_abierta' => 'Nueva solicitud',
        'solicitud_adjudicada' => 'Trabajo adjudicado',
        'oferta_recibida' => 'Tienes una oferta',
        'precio_cambiado' => 'Cambió el precio de una solicitud',
        'oferta_retirada' => 'Se cerró una negociación',
        'oferta_vencida' => 'Venció una oferta',
        'mensaje_nuevo' => 'Mensaje nuevo',
        'solicitud_finalizada' => 'Trabajo terminado',
        'solicitud_rescindida' => 'Trabajo rescindido',
        'trabajo_iniciado' => 'Trabajo iniciado',
        'reprogramacion_propuesta' => 'Proponen otra fecha de inicio',
        'reprogramacion_resuelta' => 'Respondieron la nueva fecha de inicio',
        'rescision_mutua_propuesta' => 'Proponen terminar el trabajo de común acuerdo',
        'rescision_mutua_resuelta' => 'Respondieron la propuesta de terminar el trabajo',
        'inicio_vencido' => 'El trabajo no se marcó como iniciado',
        'penalizacion_resuelta' => 'Revisamos una rescisión',
        'reincidencia_aviso' => 'Aviso sobre tu cuenta',
        'restriccion_aplicada' => 'Tu cuenta tiene una restricción',
        'restriccion_levantada' => 'Se levantó la restricción de tu cuenta',
        'ticket_respondido' => 'Soporte respondió tu consulta',
        'calificacion_registrada' => 'Recibiste una calificación',
        'sujeto_aprobado' => 'Tu registro fue revisado',
        'sujeto_rechazado' => 'Tu registro fue revisado',
        'sujeto_suspendido' => 'Aviso sobre tu cuenta',
        'sujeto_rehabilitado' => 'Tu cuenta volvió a estar activa',
        'documento_por_vencer' => 'Un documento está por vencer',
        'documento_vencido' => 'Venció un documento',
    ],

    // Una línea que invita a abrir la app; el detalle no sale en la notificación.
    'cuerpo' => [
        'nueva_solicitud_abierta' => 'Hay una solicitud nueva (#:recurso). Ábrela para ver el detalle y ofertar.',
        'solicitud_adjudicada' => 'La solicitud #:recurso quedó adjudicada. Ábrela para coordinar.',
        'oferta_recibida' => 'Hay una oferta nueva en la solicitud #:recurso. Respóndela en la app.',
        'precio_cambiado' => 'Revisa la solicitud #:recurso en la app.',
        'oferta_retirada' => 'Revisa la solicitud #:recurso en la app.',
        'oferta_vencida' => 'Revisa la solicitud #:recurso en la app.',
        'mensaje_nuevo' => 'Tienes un mensaje nuevo en la solicitud #:recurso.',
        'solicitud_finalizada' => 'El trabajo de la solicitud #:recurso terminó. Ábrelo para calificar.',
        'solicitud_rescindida' => 'El trabajo de la solicitud #:recurso se rescindió. Ábrelo para ver los detalles.',
        'trabajo_iniciado' => 'Se marcó el inicio del trabajo de la solicitud #:recurso.',
        'reprogramacion_propuesta' => 'Responde la propuesta en la solicitud #:recurso.',
        'reprogramacion_resuelta' => 'Revisa la solicitud #:recurso en la app.',
        'rescision_mutua_propuesta' => 'Responde la propuesta en la solicitud #:recurso.',
        'rescision_mutua_resuelta' => 'Revisa la solicitud #:recurso en la app.',
        'inicio_vencido' => 'Reprogramen el inicio o rescindan el trabajo de la solicitud #:recurso.',
        'penalizacion_resuelta' => 'Revisa el resultado en la solicitud #:recurso.',
        'reincidencia_aviso' => 'Abre la app para ver el detalle.',
        'restriccion_aplicada' => 'Abre la app para ver el detalle.',
        'restriccion_levantada' => 'Ya puedes operar con normalidad.',
        'ticket_respondido' => 'Abre la app para leer la respuesta.',
        'calificacion_registrada' => 'Abre la app para verla.',
        'sujeto_aprobado' => 'Abre la app para ver el resultado.',
        'sujeto_rechazado' => 'Abre la app para ver el resultado.',
        'sujeto_suspendido' => 'Abre la app para ver el detalle.',
        'sujeto_rehabilitado' => 'Ya puedes operar con normalidad.',
        'documento_por_vencer' => 'Abre la app para subir uno vigente a tiempo.',
        'documento_vencido' => 'Abre la app para subir uno vigente.',
    ],
];
