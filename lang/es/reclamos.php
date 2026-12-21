<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Reclamos y reembolsos del marketplace (ADR 0033 y 0039)
    |--------------------------------------------------------------------------
    |
    | El cliente (hasta 72 horas después de `ejecutada`) o el proveedor abren una
    | reclamo por servicio; soporte media; un administrador resuelve; ambas partes
    | pueden apelar una vez. Los reembolsos se liquidan entre las partes fuera de la
    | app (ADR 0034). Español neutro, tuteo (CLAUDE.md, «Tuteo estándar»).
    */

    'campos' => [
        'motivo' => 'motivo',
        'detalle' => 'detalle',
        'monto_en_reclamo' => 'monto reclamado',
        'texto' => 'mensaje',
        'pruebas' => 'pruebas',
        'resultado' => 'resultado',
        'monto_reembolso' => 'monto del reembolso',
        'derivada_a_seguro' => 'derivación al seguro',
        'mala_fe_cliente' => 'mala fe del cliente',
    ],

    'estado' => [
        'abierta' => 'Abierto',
        'en_revision' => 'En revisión',
        'resuelta' => 'Resuelto',
        'retirada' => 'Retirado',
    ],

    'motivo' => [
        'cobertura_incompleta' => 'Cobertura incompleta',
        'mala_aplicacion' => 'Mala aplicación',
        'dano_a_cultivos_o_terceros' => 'Daño a cultivos o a terceros',
        'producto_distinto' => 'Producto distinto al pactado',
        'equipo_ausente' => 'Equipo ausente',
        'evidencia_faltante' => 'Evidencia faltante',
        'cobro_indebido' => 'Cobro indebido',
        'trato_inadecuado' => 'Trato inadecuado',
        'cobro_pendiente' => 'Cobro pendiente',
        'acceso_negado' => 'Acceso negado al lote',
        'calificacion_abusiva' => 'Calificación abusiva',
    ],

    'resultado' => [
        'a_favor_cliente' => 'A favor del cliente',
        'a_favor_proveedor' => 'A favor del proveedor',
        'parcial' => 'Reembolso parcial',
        'sin_lugar' => 'Sin lugar',
        'retirada' => 'Retirado',
    ],

    'historial' => [
        'retirada' => 'La parte que abrió el reclamo lo retiró.',
    ],

    'errores' => [
        'servicio_ajeno' => 'El servicio no existe.',
        'reclamo_ajeno' => 'El reclamo no existe.',
        'sin_proveedor' => 'Tu cuenta no pertenece a ningún proveedor.',
        'ya_existe' => 'Este servicio ya tiene un reclamo. Hay uno solo por servicio.',
        'motivo_invalido' => 'El motivo «:motivo» no corresponde a tu lado del reclamo.',
        'servicio_no_declamable' => 'Un servicio «:estado» no admite este reclamo.',
        'plazo_vencido' => 'El plazo para abrir el reclamo venció.',
        'monto_invalido' => 'El monto reclamado debe ser mayor que cero y no puede superar :monto.',
        'texto_requerido' => 'Escribe el mensaje.',
        'motivo_requerido' => 'Indica el motivo de la decisión.',
        'no_admite_mensajes' => 'El reclamo ya no admite mensajes: si fue resuelto, puedes apelar.',
        'no_se_retira' => 'El reclamo ya está resuelto: no se puede retirar.',
        'solo_quien_la_abrio' => 'Solo quien abrió el reclamo puede retirarlo.',
        'no_se_apela' => 'Solo se puede apelar un reclamo resuelto, y una sola vez.',
        'apelacion_vencida' => 'El plazo para apelar venció.',
        'no_se_resuelve' => 'El reclamo ya fue resuelto o retirado.',
        'transicion_no_permitida' => 'El reclamo no puede pasar de «:desde» a «:hacia».',
        'reembolso' => [
            'negativo' => 'El reembolso no puede ser negativo.',
            'sin_reembolso' => 'Un resultado a favor del proveedor o sin lugar no lleva reembolso.',
            'requiere_reembolso' => 'Este resultado exige un reembolso mayor que cero.',
            'excede_monto' => 'El reembolso no puede pasar del monto del servicio.',
            'parcial_no_total' => 'Un resultado parcial reembolsa menos que el monto total: para reembolsar todo, resuelve a favor del cliente.',
        ],
    ],

    // Panel del administrador: cola, ficha y resolución.
    'panel' => [
        'filtro_busqueda_placeholder' => 'Buscar en el detalle del reclamo',
        'titulo' => 'Reclamos',
        'subtitulo' => 'Reclamos de clientes y proveedores sobre los servicios. Soporte media y un administrador resuelve indicando el motivo; los reembolsos se liquidan entre las partes fuera de la app.',
        'vacio_titulo' => 'Todavía no hay reclamos',
        'vacio_detalle' => 'Aparecen cuando un cliente o un proveedor abre un reclamo sobre un servicio.',
        'filtro_estado' => 'Estado',
        'filtro_abierta_por' => 'Abierto por',
        'filtro_abierta_por_opcion_cliente' => 'Cliente',
        'filtro_abierta_por_opcion_proveedor' => 'Operador',
        'filtro_todos' => 'Todos',
        'filtro_vacio_titulo' => 'Sin resultados para este filtro',
        'filtro_vacio_detalle' => 'Cambia el estado, quien lo abrió o la búsqueda para ver más reclamos.',
        'paginacion_aria' => 'Paginación de reclamos',
        'col_reclamo' => 'Reclamo',
        'col_motivo' => 'Motivo',
        'col_proveedor' => 'Proveedor',
        'col_monto' => 'Monto reclamado',
        'col_estado' => 'Estado',
        'de_servicio' => 'servicio #:solicitud',
        'abierta_por_cliente' => 'Lo abrió el cliente',
        'abierta_por_proveedor' => 'Lo abrió el proveedor',
        'apelada' => 'Apelado',
        'ver' => 'Ver',
        'volver' => 'Volver a reclamos',
        'ver_solicitud' => 'Ver la solicitud',
        'detalle_titulo' => 'Reclamo #:id',
        'detalle_subtitulo' => ':cliente · servicio #:solicitud',
        'tomar' => 'Atender el reclamo',
        'tomada' => 'El reclamo quedó en revisión a tu cargo.',
        'resolver' => 'Resolver',
        'resolver_titulo' => 'Resolver el reclamo #:id',
        'resolver_mensaje' => 'La decisión queda registrada con tu nombre y el motivo, y avisa a ambas partes. Agrocom ajusta su comisión en la misma proporción que el reembolso. Las partes pueden apelar una sola vez, dentro de 7 días.',
        'resultado_etiqueta' => 'Resultado',
        'resultado_placeholder' => 'Elige el resultado',
        'reembolso_etiqueta' => 'Reembolso',
        'reembolso_ayuda' => 'Monto que se reembolsa al cliente, fuera de la app. Reclamado: :monto. A favor del proveedor o sin lugar: 0.',
        'motivo_etiqueta' => 'Motivo de la decisión',
        'motivo_ayuda' => 'Lo ven ambas partes.',
        'seguro_etiqueta' => 'Daño probado: derivar al seguro del proveedor',
        'mala_fe_etiqueta' => 'Mala fe del cliente (solo si el resultado es «Sin lugar»): queda en su reputación',
        'resuelta' => 'El reclamo quedó resuelto y se avisó a las partes.',
        'kpi_monto' => 'Monto reclamado',
        'kpi_monto_pie' => 'Tope del reembolso',
        'kpi_ronda' => 'Ronda',
        'kpi_ronda_pie' => 'Original',
        'campo_responde' => 'Fecha límite de respuesta',
        'kpi_responde_pie' => 'La contraparte tiene 48 horas',
        'seccion_reclamo' => 'El reclamo',
        'campos_contador' => ':cantidad campos',
        'campo_motivo' => 'Motivo',
        'campo_abierta_por' => 'Abierto por',
        'campo_cliente' => 'Cliente',
        'campo_proveedor' => 'Proveedor',
        'campo_detalle' => 'Detalle',
        'conversacion_titulo' => 'Conversación',
        'conversacion_vacia' => 'Todavía nadie escribió. Pide información a la contraparte si hace falta.',
        'mensaje_etiqueta' => 'Mensaje de soporte',
        'pide_informacion' => 'Es un pedido de información a la contraparte (tiene 48 horas para responder)',
        'enviar' => 'Enviar',
        'mensaje_enviado' => 'El mensaje quedó en la conversación.',
        'resoluciones_titulo' => 'Resoluciones',
        'resoluciones_vacio' => 'Todavía no hay una resolución.',
        'autor_cliente' => 'Cliente',
        'autor_proveedor' => 'Proveedor',
        'autor_soporte' => 'Soporte',
        'tipo_informacion' => 'Pedido de información',
        'tipo_apelacion' => 'Apelación',
        'resolucion_titulo' => 'Ronda :ronda: :resultado',
        'resolucion_reembolso' => 'Reembolso: :monto',
        'resolucion_comision' => 'Ajuste de comisión: :monto',
        'resolucion_seguro' => 'Derivado al seguro',
        'resolucion_mala_fe' => 'Mala fe del cliente',
    ],

    // Retención (ADR 0047, punto 9): el texto de las partes se borra 12 meses después del cierre del servicio.
    'retencion' => [
        'texto_purgado' => '[texto eliminado por antigüedad]',
    ],
];
