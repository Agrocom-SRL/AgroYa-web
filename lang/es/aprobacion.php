<?php

/*
 * Vocabulario común del ciclo de aprobación de proveedores, operadores
 * y drones (ADR 0032). Lo comparten `Proveedores`, `Flota` y las pantallas del
 * panel, por eso vive aparte de los catálogos de cada módulo.
 */
return [
    'estado' => [
        'pendiente' => 'Pendiente',
        'aprobado' => 'Aprobado',
        'suspendido' => 'Suspendido',
        'rechazado' => 'Rechazado',
        'baja' => 'Eliminado',
    ],
    'maquina_aria' => 'Estado de aprobación',
    // Qué significa cada estado, para el párrafo bajo la máquina de estados.
    'ayuda' => [
        'pendiente' => 'Está en revisión: todavía no puede operar ni recibir ofertas. Revisa sus documentos y decide si lo apruebas o lo rechazas.',
        'aprobado' => 'Está aprobado y puede operar y recibir ofertas. Si hay un problema, puedes suspenderlo o eliminarlo indicando el motivo.',
        'suspendido' => 'Está suspendido: no recibe ofertas hasta que lo rehabilites. Si no volverá a operar, elimínalo indicando el motivo.',
        'rechazado' => 'Fue rechazado y el motivo ya se le informó. Puede corregir y reenviar su solicitud a revisión.',
        'baja' => 'Está eliminado y no vuelve a operar.',
    ],
    'accion' => [
        'aprobar' => 'Aprobar',
        'rechazar' => 'Rechazar',
        'suspender' => 'Suspender',
        'rehabilitar' => 'Rehabilitar',
        'dar_de_baja' => 'Eliminar',
        'reenviar' => 'Reenviar a revisión',
    ],
    'sujeto' => [
        'proveedor' => 'Operador',
        'operador' => 'Operador',
        'dron' => 'Dron',
        'cliente' => 'Cliente',
    ],
    // «Aprobar todo» (ADR 0103): lo de una cuenta en una sola decisión.
    'total' => [
        'boton' => 'Aprobar todo',
        'titulo' => 'Aprobar todo lo de «:nombre»',
        'mensaje' => 'Queda aprobado de una vez, aunque falte algo.',
        'por_aprobar' => 'Se aprueba',
        'faltan' => 'Falta, pero no lo impide',
        'no_se_tocan' => 'No cambia',
        'cuenta' => 'La cuenta',
        'proveedor' => 'El proveedor :nombre',
        'dron' => 'Dron :nombre',
        'fotos_del_dron' => 'Fotos del dron :nombre',
        'rechazado' => ':nombre (rechazado antes)',
        'dron_en_estado' => 'Dron :nombre, :estado',
        'sin_dron' => 'Un dron registrado: sin él no puede ofertar',
        'equipo' => 'El equipo con el que puede ofertar',
        'motivo_etiqueta' => 'Motivo (opcional)',
        'motivo_ayuda' => 'Queda en el historial con tu nombre; la persona no lo ve. Máximo 255 caracteres.',
        'hecho' => 'Todo quedó aprobado.',
        'nada' => 'No quedaba nada por aprobar.',
        'errores' => [
            'imposible' => 'No se aprobó nada. :causa',
            'cambio' => 'No se aprobó nada: los datos cambiaron mientras confirmabas. Revísalos y vuelve a aprobar.',
            'estado' => 'La cuenta o su proveedor está en estado «:estado» y esta acción no lo cambia.',
        ],
    ],
    // Lo que queda en el historial del panel al aprobar; nunca lo ve la persona.
    'constancia' => [
        'faltaba' => 'Faltaba: :faltaba.',
        'motivo' => 'Motivo: :motivo',
        'propio' => 'Lo aprobó la misma persona que lo registró.',
        'fotos' => 'fotos del dron',
    ],
    'errores' => [
        'transicion_invalida' => 'No se puede :accion: el estado actual es «:estado».',
        'motivo_requerido' => 'Indica el motivo para :accion.',
        'sin_permiso' => 'No tienes permiso para esta acción.',
        // Compuerta de la cuenta de app (ADR 0046, punto 12): lo que se le dice a quien todavía no puede operar en el mercado.
        'cuenta_no_aprobada_pendiente' => 'Tu cuenta está en revisión. Cuando la aprobemos podrás publicar y negociar; mientras tanto puedes revisar tus datos.',
        'cuenta_no_aprobada_rechazado' => 'No aprobamos tu cuenta. Revisa el motivo, corrige lo que falta y envíala de nuevo a revisión.',
        'cuenta_restringida_suspension' => 'Tu cuenta está suspendida por rescisiones repetidas: no puedes ofertar, publicar ni aceptar hasta que termine. Tus trabajos ya adjudicados siguen y puedes terminarlos.',
        'cuenta_restringida_revision' => 'Un administrador está revisando tu cuenta por rescisiones repetidas: no puedes ofertar, publicar ni aceptar mientras dure. Tus trabajos ya adjudicados siguen.',
        'cuenta_no_aprobada_suspendido' => 'Tu cuenta está suspendida y no puede operar en el mercado. Escríbenos si crees que es un error.',
        'cuenta_no_aprobada_baja' => 'Tu cuenta fue eliminada y no puede operar en el mercado.',
        'cuenta_en_espera_cliente' => 'Tu cuenta está en espera: no puedes publicar solicitudes nuevas por ahora. Tus solicitudes y trabajos en curso siguen igual.',
        'cuenta_en_espera_proveedor' => 'Tu cuenta está en espera: no recibes ni puedes ofertar en solicitudes nuevas por ahora. Tus trabajos en curso siguen igual.',
        'cuenta_no_aprobada_aprobado' => 'Tu cuenta está aprobada.',
        'aprobacion_propia' => 'No puedes aprobar tu propia cuenta. Pide a otra persona de la oficina que la revise y la apruebe.',
    ],

    // Cuenta «en espera» (ADR 0066): marca manual de un administrador que no bloquea la cuenta.
    'espera' => [
        'alcance_cliente' => 'No puedes publicar solicitudes nuevas por ahora.',
        'alcance_proveedor' => 'No recibes solicitudes nuevas por ahora.',
        'errores' => [
            'motivo_requerido' => 'Indica el motivo para poner o quitar la cuenta de espera.',
            'ya_esta_en_espera' => 'La cuenta ya está en espera.',
            'no_esta_en_espera' => 'La cuenta no está en espera.',
            'sin_cuenta' => 'Este registro no tiene una cuenta de la app: no hay nada que poner en espera.',
            'cuenta_dada_de_baja' => 'La cuenta fue eliminada: no se puede poner en espera.',
        ],
    ],
];
