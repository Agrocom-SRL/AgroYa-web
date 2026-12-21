<?php

/*
 * Flota del marketplace (ADR 0029): drones con dueño y equipos. Los textos del
 * ciclo de aprobación viven en `aprobacion.php`.
 */
return [
    'origen' => [
        'flota_agrocom' => 'Flota de Agrocom',
        'vendido_por_agrocom' => 'Vendido por Agrocom',
        'externo' => 'Externo',
    ],

    'campos' => [
        'marca' => 'marca',
        'modelo' => 'modelo',
        'capacidad_tanque_l' => 'capacidad del tanque',
        'proveedor_id' => 'proveedor',
        'operador_id' => 'operador',
        'dron_id' => 'dron',
        'en_linea' => 'estado en línea',
        'lat' => 'latitud',
        'lng' => 'longitud',
        'equipo_id' => 'equipo',
        'vigente_desde' => 'inicio de la vigencia',
        'vigente_hasta' => 'fin de la vigencia',
    ],

    'errores' => [
        'sin_proveedor' => 'Tu cuenta no es titular de ningún proveedor.',
        'sin_equipos' => 'No tienes equipos vigentes para declarar disponibilidad.',
        'proveedor_no_admite_altas' => 'Tu proveedor está rechazado, suspendido o eliminado: ya no puedes hacer nuevos registros.',
        'fotos_de_dron_llenas' => 'Un dron admite hasta :maximo fotos. Elimina una para subir otra.',
        'dron_ajeno' => 'No encontramos ese dron entre los tuyos.',
        'motivo_requerido' => 'Indica el motivo del rechazo.',
        'fotos_incompletas' => 'Sube al menos una foto del dron y apruébala antes de aprobar el dron.',
        'equipo_ajeno' => 'No encontramos ese equipo entre los tuyos.',
        'dron_no_editable' => 'Un dron aprobado no se edita. Si es otro dron, regístralo como uno nuevo.',
        'operador_ajeno' => 'Ese operador no es de tu proveedor.',
        'integrante_no_disponible' => 'El :rol no está disponible: debe estar pendiente o aprobado.',
        'integrante_en_otro_equipo' => 'El :rol ya está en otro equipo vigente en esas fechas.',
        'dron_no_operable' => 'El dron no está disponible: debe estar pendiente o aprobado.',
        'vigencia_invalida' => 'La vigencia no es válida. Una vigencia solo se acorta, nunca se alarga.',
    ],

    // Alta a mano en el panel: el mismo registro que la app, pendiente de aprobación.
    'alta_manual' => [
        'registrar' => 'Registrar dron',
        'titulo' => 'Registrar dron',
        'subtitulo' => 'Para el dron de un proveedor que llega a la oficina. Queda pendiente: otra persona de la oficina lo aprueba con sus documentos y sus fotos; tú no podrás aprobarlo.',
        'registrado' => 'El dron quedó registrado y pendiente de aprobación. Faltan sus fotos.',
        'seccion_dron' => 'Datos del dron',
        'campo_proveedor' => 'Proveedor dueño del dron',
        'campo_proveedor_placeholder' => 'Elige un proveedor',
        'campo_marca' => 'Marca',
        'campo_modelo' => 'Modelo',
        'campo_capacidad' => 'Capacidad del tanque (L)',
        'estado_form' => 'Queda pendiente de aprobación al guardar.',
        'guardar' => 'Registrar dron',
    ],

    'drones' => [
        'titulo' => 'Drones',
        'subtitulo' => 'Los drones del marketplace con su dueño. Ninguno recibe ofertas sin tu aprobación ni sin documentos vigentes.',
        'filtro_origen' => 'Origen',
        'filtro_busqueda_placeholder' => 'Buscar por marca o modelo',
        'filtro_vacio_titulo' => 'Ningún dron coincide',
        'filtro_vacio_detalle' => 'Prueba con otros filtros o límpialos para ver todos los drones.',
        'vacio_titulo' => 'Todavía no hay drones',
        'vacio_detalle' => 'Los drones aparecen cuando un proveedor los registra desde la app o los registras con «Registrar dron».',
        'col_dron' => 'Dron',
        'col_dueno' => 'Dueño',
        'col_capacidad' => 'Tanque',
        'col_ciclos' => 'Ciclos',
        'col_estado' => 'Estado',
        'litros' => ':litros L',
        'paginacion_aria' => 'Paginación de drones',
        'volver' => 'Volver a drones',
        'kpi_capacidad' => 'Capacidad del tanque',
        'kpi_ciclos' => 'Ciclos de batería',
        'kpi_ciclos_pie' => 'Suben con cada recarga',
        'seccion_datos' => 'Datos del dron',
        'seccion_equipos' => 'Equipos',
        'campo_marca' => 'Marca',
        'campo_modelo' => 'Modelo',
        'campo_origen' => 'Origen',
        'campo_dueno' => 'Dueño',
        'campo_operador' => 'Operador',
        'campo_aprobado' => 'Aprobado el',
        'equipos_vacio_titulo' => 'Sin equipos',
        'equipos_vacio_detalle' => 'El dron todavía no está en ningún equipo.',
    ],

    // Rótulos del equipo (operador + dron) en la ficha del dron y en los errores de armado.
    'equipos' => [
        'rol' => [
            'operador' => 'operador',
            'dron' => 'dron',
        ],
        'col_operador' => 'Operador',
        'col_vigencia' => 'Vigencia',
        'sin_fin' => 'sin fecha de fin',
    ],

    // Revisión de las fotos de un dron (ADR 0042 y 0091): el proveedor sube las que quiera, sin tipo; el administrador aprueba o rechaza cada una.
    'fotos' => [
        'titulo' => 'Foto :numero',
        'estado' => [
            'en_revision' => 'En revisión',
            'aprobada' => 'Aprobada',
            'rechazada' => 'Rechazada',
        ],
        'seccion' => 'Fotos del dron',
        'ayuda' => 'El cliente ve las fotos aprobadas al comparar ofertas. Para aprobar el dron, al menos una foto debe estar aprobada.',
        'faltan' => 'El dron todavía no tiene ninguna foto aprobada.',
        'completas' => 'El dron tiene al menos una foto aprobada.',
        'vacio_titulo' => 'El proveedor todavía no subió fotos',
        'vacio_detalle' => 'Sin al menos una foto aprobada no puedes aprobar el dron. El proveedor las sube desde la app.',
        'alt' => 'Foto del dron',
        'motivo_rechazo' => 'Rechazada. Motivo: :motivo',
        'aprobar' => 'Aprobar',
        'rechazar' => 'Rechazar',
        'rechazar_titulo' => 'Rechazar la foto',
        'rechazar_mensaje' => 'El proveedor ve el motivo y puede subir otra foto.',
        'motivo_etiqueta' => 'Motivo del rechazo',
        'aprobada' => 'Aprobaste la foto.',
        'rechazada' => 'Rechazaste la foto. El proveedor ve el motivo.',
        'motivo_requerido' => 'Escribe el motivo del rechazo.',
    ],

    // Verificación › Fotos de drones (ADR 0096, F2b).
    'bandeja_fotos' => [
        'titulo' => 'Fotos de drones',
        'subtitulo' => 'Las fotos que suben los operadores de sus drones. El cliente ve las aprobadas al comparar ofertas, y un dron necesita al menos una aprobada para aprobarse.',
        'filtro_estado' => 'Estado',
        'filtro_todos' => 'Todos',
        'buscador_placeholder' => 'Buscar por marca o modelo',
        'vacio_titulo' => 'No hay fotos de drones',
        'vacio_detalle' => 'Cuando un operador suba fotos de su dron, aparecerán aquí para revisarlas.',
        'filtro_vacio_titulo' => 'Ninguna foto coincide',
        'filtro_vacio_detalle' => 'Cambia el estado o la búsqueda para ver otras fotos.',
        'cuadricula_aria' => 'Fotos de drones',
        'paginacion_aria' => 'Páginas de fotos de drones',
        'dron_sin_nombre' => 'Dron sin marca ni modelo',
    ],
];
