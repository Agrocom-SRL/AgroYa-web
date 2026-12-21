<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tickets de soporte (ADR 0057)
    |--------------------------------------------------------------------------
    |
    | La persona le escribe a soporte desde su app (reclamo, queja, sugerencia, consulta
    | o problema técnico) y soporte responde desde el panel. No es el reclamo de un servicio
    | entre partes (lang/es/reclamos.php). Español neutro, tuteo (CLAUDE.md, «Tuteo estándar»).
    */

    'campos' => [
        'categoria' => 'categoría',
        'asunto' => 'asunto',
        'detalle' => 'detalle',
        'app' => 'app',
        'version_app' => 'versión de la app',
        'solicitud_id' => 'servicio',
        'texto' => 'mensaje',
        'capturas' => 'capturas',
        'capturas.*' => 'captura',
    ],

    'estado' => [
        'abierto' => 'Abierto',
        'en_atencion' => 'En atención',
        'respondido' => 'Respondido',
        'cerrado' => 'Cerrado',
    ],

    'categoria' => [
        'reclamo' => 'Reclamo',
        'queja' => 'Queja',
        'sugerencia' => 'Sugerencia',
        'consulta' => 'Consulta',
        'problema_tecnico' => 'Problema técnico',
    ],

    'historial' => [
        'autocierre' => 'Se cerró solo: no hubo respuesta en :dias días.',
    ],

    'errores' => [
        'ticket_ajeno' => 'El ticket no existe.',
        'adjunto_ajeno' => 'La captura no existe.',
        'servicio_ajeno' => 'El servicio no existe.',
        'sin_cuenta_de_app' => 'Solo las cuentas de las apps escriben a soporte.',
        'app_incorrecta' => 'Esta cuenta escribe desde la app «:app».',
        'categoria_invalida' => 'Elige una categoría de la lista.',
        'categoria_reclamo' => 'Para un reclamo sobre un trabajo, abre el trabajo y usa «Reportar un problema».',
        'texto_requerido' => 'Escribe el texto.',
        'limite_de_abiertos' => 'Ya tienes :maximo tickets sin cerrar. Cierra alguno o espera la respuesta de soporte antes de enviar otro.',
        'no_admite_mensajes' => 'El ticket está cerrado: reábrelo para escribir.',
        'ya_cerrado' => 'El ticket ya está cerrado.',
        'no_esta_cerrado' => 'El ticket no está cerrado.',
        'reapertura_vencida' => 'Pasaron más de :dias días desde que se cerró: abre un ticket nuevo.',
        'limite_de_adjuntos' => 'Un ticket admite hasta :maximo capturas en total.',
        'adjunto_muy_grande' => 'Cada captura debe pesar menos de :maximo KB.',
        'transicion_no_permitida' => 'El ticket no puede pasar de «:desde» a «:hacia».',
    ],

    // Panel de soporte: bandeja, ficha y respuesta.
    'panel' => [
        'titulo' => 'Tickets de soporte',
        'subtitulo' => 'Lo que clientes y proveedores le escriben a soporte desde las apps: reclamos, quejas, sugerencias, consultas y problemas técnicos. Responde en el hilo y la persona recibe el aviso en su app.',
        'filtro_busqueda_placeholder' => 'Buscar por asunto o detalle',
        'vacio_titulo' => 'Todavía no hay tickets',
        'vacio_detalle' => 'Aparecen cuando alguien le escribe a soporte desde la app.',
        'filtro_estado' => 'Estado',
        'filtro_categoria' => 'Categoría',
        'filtro_tipo_cuenta' => 'Tipo de cuenta',
        'filtro_tipo_cuenta_opcion_cliente' => 'Cliente',
        'filtro_tipo_cuenta_opcion_proveedor' => 'Operador',
        'filtro_todos' => 'Todos',
        'filtro_vacio_titulo' => 'Sin resultados para este filtro',
        'filtro_vacio_detalle' => 'Cambia el estado, la categoría, el tipo de cuenta o la búsqueda para ver más tickets.',
        'paginacion_aria' => 'Paginación de tickets',
        'col_ticket' => 'Ticket',
        'col_categoria' => 'Categoría',
        'col_autor' => 'Autor',
        'col_actividad' => 'Última actividad',
        'col_estado' => 'Estado',
        'ver' => 'Ver',
        'volver' => 'Volver a tickets',
        'detalle_titulo' => 'Ticket #:id',
        'detalle_subtitulo' => ':asunto',
        'autor_cliente' => 'Cliente',
        'autor_proveedor' => 'Proveedor',
        'autor_soporte' => 'Soporte',
        'app_cliente' => 'App del cliente',
        'app_operador' => 'App del operador',
        'tomar' => 'Atender el ticket',
        'tomado' => 'El ticket quedó en atención a tu cargo.',
        'cerrar' => 'Cerrar',
        'cerrado' => 'El ticket quedó cerrado.',
        'reabrir' => 'Reabrir',
        'reabierto' => 'El ticket volvió a quedar abierto.',
        'campo_actividad' => 'Última actividad',
        'kpi_mensajes' => 'Mensajes',
        'kpi_mensajes_pie' => 'En el hilo',
        'kpi_capturas' => 'Capturas',
        'kpi_capturas_pie' => 'Adjuntas al ticket',
        'seccion_ticket' => 'El ticket',
        'campos_contador' => ':cantidad campos',
        'campo_categoria' => 'Categoría',
        'campo_autor' => 'Escrito por',
        'campo_app' => 'Desde',
        'campo_version' => 'Versión de la app',
        'campo_servicio' => 'Servicio',
        'campo_atendido_por' => 'Atiende',
        'campo_detalle' => 'Detalle',
        'campo_enviado' => 'Enviado',
        'campo_cierre' => 'Cierre',
        'cierre_por' => 'Cerrado por :quien el :fecha',
        'cierre_quien_cliente' => 'el cliente',
        'cierre_quien_proveedor' => 'el proveedor',
        'cierre_quien_soporte' => 'soporte',
        'cierre_quien_sistema' => 'el sistema (sin respuesta)',
        'ver_servicio' => 'Ver la solicitud #:solicitud',
        'capturas_titulo' => 'Capturas',
        'capturas_vacio' => 'Sin capturas.',
        'captura_de' => 'Captura :numero',
        'conversacion_titulo' => 'Conversación',
        'conversacion_vacia' => 'Todavía nadie respondió.',
        'mensaje_etiqueta' => 'Respuesta de soporte',
        'enviar' => 'Responder',
        'mensaje_enviado' => 'La respuesta quedó en el hilo y se avisó a la persona.',
        'cerrado_aviso' => 'El ticket está cerrado: reábrelo para responder.',
        'sin_autor' => 'Cuenta eliminada',
    ],
];
