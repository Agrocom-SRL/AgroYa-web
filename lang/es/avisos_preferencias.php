<?php

/*
 * Texto de las preferencias de aviso (ADR 0071): el título y la descripción de cada categoría que la app muestra en su pantalla
 * de avisos. Apagar una categoría solo calla el push; el aviso sigue en la bandeja.
 */

return [
    'categorias' => [
        'nuevas_solicitudes' => [
            'titulo' => 'Nuevas solicitudes',
            'descripcion' => 'Cuando se publica una solicitud que coincide con tus filtros. Suena como alarma.',
        ],
        'ofertas_recibidas' => [
            'titulo' => 'Ofertas recibidas',
            'descripcion' => 'Cuando llega una oferta o una contraoferta a una solicitud.',
        ],
        'estado_de_mis_ofertas' => [
            'titulo' => 'Estado de las ofertas',
            'descripcion' => 'Cuando una oferta se rechaza, se retira, vence, se cierra o la solicitud se adjudica a otro.',
        ],
        'cambios_de_solicitud' => [
            'titulo' => 'Cambios en las solicitudes',
            'descripcion' => 'Cuando cambia el precio, se edita o se reabre una solicitud en la que ofertaste.',
        ],
        'adjudicacion' => [
            'titulo' => 'Adjudicación',
            'descripcion' => 'Cuando un trabajo se adjudica, se te asigna o cambia de proveedor.',
        ],
        'cancelaciones' => [
            'titulo' => 'Cancelaciones',
            'descripcion' => 'Cuando se cancela una solicitud o se queda sin proveedor.',
        ],
        'rescisiones' => [
            'titulo' => 'Rescisiones',
            'descripcion' => 'Cuando se rescinde un trabajo o se propone terminarlo de común acuerdo.',
        ],
        'mensajes' => [
            'titulo' => 'Mensajes',
            'descripcion' => 'Cuando la otra parte te escribe en la conversación de una solicitud.',
        ],
        'trabajo' => [
            'titulo' => 'Trabajo',
            'descripcion' => 'Inicio, reprogramación, finalización del trabajo y calificaciones.',
        ],
        'cuenta' => [
            'titulo' => 'Tu cuenta',
            'descripcion' => 'Aprobación, restricciones, documentos y recordatorios. Sigue llegando aunque apagues todos los avisos.',
        ],
        'soporte' => [
            'titulo' => 'Soporte',
            'descripcion' => 'Cuando soporte responde tu consulta.',
        ],
    ],
    'errores' => [
        'categoria_desconocida' => 'La categoría «:categoria» no existe para tu cuenta.',
        'sin_rol' => 'Tu rol no gestiona preferencias de avisos.',
    ],
];
