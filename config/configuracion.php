<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Catálogo de claves de configuración del sistema (tarea 78, HU-55)
    |--------------------------------------------------------------------------
    |
    | Llaves y tokens con que el sistema se parametriza — separado a propósito
    | de los datos de la empresa (`/panel/organizacion`, pestaña Facturación,
    | otra mitad de la misma tarea). `/panel/configuracion` pinta esta lista
    | agrupada por `grupo`, cruzada con lo que haya en `plt_configuraciones`.
    |
    | `respaldo` es la ruta de `config()` que responde cuando NO hay fila en la
    | base para esa clave (resolución en cascada: la base manda si existe,
    | `config()`/`.env` es el respaldo — nunca al revés). `null` significa que
    | no hay valor por defecto: la ausencia no rompe nada, el consumidor sigue
    | funcionando sin ese dato (p. ej. sin llave de Google Maps, el sistema
    | sigue con Leaflet + Esri).
    |
    */

    'claves' => [
        // `tipo`/`valor_activado` (default 'texto' si se omiten): la pantalla
        // los usa para decidir qué control pintar (`ListarConfiguracionPorGrupo`,
        // `configuracion/index.blade.php`). Hoy ninguna clave es `switch`.
        //
        // `formato` (default 'normal'): el ancho y el control del campo en la pantalla.
        // 'corto' ocupa media fila en escritorio (dos por fila) y la fila entera en móvil;
        // 'normal' y 'largo' (un valor largo, un token) ocupan la fila entera. La vista lo lee
        // de acá, nunca lo decide por clave.
        //
        // `enmascarar` (default = `es_secreto`): solo presentación. El formulario no muestra
        // el valor (campo vacío, ojo, insignia «Configurada» y los últimos 4), pero la clave
        // sigue sin ser secreta para quien la consume.
        //
        // Llave de navegador: queda a la vista en el HTML del mapa (ADR 0080, enmienda de la 0016),
        // así que NO es secreta: `LecturaConfiguracion` la entrega igual al mapa. El formulario
        // la muestra enmascarada (pedido del dueño, 10/12/2026). Se sigue guardando cifrada en reposo.
        'mapas.google_maps_api_key' => [
            'grupo' => 'mapas',
            'es_secreto' => false,
            'enmascarar' => true,
            'respaldo' => null,
        ],

        // Correo saliente (códigos de verificación, recuperar el acceso, restablecer
        // del panel): una cuenta de Gmail o de Google Workspace. Son tres campos:
        // remitente (usuario SMTP y dirección From a la vez), contraseña de
        // aplicación (secreto, cifrado en reposo y nunca se muestra) y nombre
        // visible. La conexión es fija (`ConfiguracionDeCorreo`): smtp.gmail.com,
        // 465, SSL. Sin remitente y contraseña en la base, el sistema sigue
        // enviando con lo que ya está en `.env` (Mailpit en desarrollo).
        'correo.password' => [
            'grupo' => 'correo',
            'es_secreto' => true,
            'sin_ultimos4' => true,
            'respaldo' => 'mail.mailers.smtp.password',
        ],
        'correo.remitente' => [
            'grupo' => 'correo',
            'es_secreto' => false,
            'respaldo' => 'mail.from.address',
        ],
        'correo.remitente_nombre' => [
            'grupo' => 'correo',
            'es_secreto' => false,
            'respaldo' => null,
            'predeterminado' => 'AgroYa',
        ],

        // Correos al buzón administrativo (ADR 0110): sin destinatarios van a los administradores activos con correo.
        'correo.avisos_activos' => ['grupo' => 'correo', 'es_secreto' => false, 'respaldo' => null, 'predeterminado' => '1'],
        'correo.avisos_destinatarios' => ['grupo' => 'correo', 'es_secreto' => false, 'respaldo' => null],

        // Oleadas de aviso de nuevas solicitudes (ADR 0099, B): cada cuántos minutos pasa al siguiente anillo, de cuántas cuentas es cada
        // anillo y tras cuántas horas sin respuesta un aviso pasa a «en visto».
        'oleadas.minutos_normal' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.minutos_normal'],
        'oleadas.minutos_urgente' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.minutos_urgente'],
        'oleadas.tamano_anillo' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.tamano_anillo'],
        'oleadas.horas_en_visto' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.horas_en_visto'],

        // Solicitudes preferentes (ADR 0120). El grupo no está en `grupos`: no sale en la pantalla genérica de Configuración.
        'preferentes.encendida' => ['grupo' => 'preferentes', 'es_secreto' => false, 'respaldo' => 'negociacion.preferentes.encendida'],
        'preferentes.minutos' => ['grupo' => 'preferentes', 'es_secreto' => false, 'respaldo' => 'negociacion.preferentes.minutos'],
        'preferentes.criterios_exigidos' => ['grupo' => 'preferentes', 'es_secreto' => false, 'respaldo' => 'negociacion.preferentes.criterios_exigidos'],
        'preferentes.hectareas_minimas' => ['grupo' => 'preferentes', 'es_secreto' => false, 'respaldo' => 'negociacion.preferentes.hectareas_minimas'],
        'preferentes.limpiezas' => ['grupo' => 'preferentes', 'es_secreto' => false, 'respaldo' => 'negociacion.preferentes.limpiezas'],
        'preferentes.cultivos' => ['grupo' => 'preferentes', 'es_secreto' => false, 'respaldo' => 'negociacion.preferentes.cultivos'],
        'preferentes.provincias' => ['grupo' => 'preferentes', 'es_secreto' => false, 'respaldo' => 'negociacion.preferentes.provincias'],
    ],

    // Conexión fija del correo saliente: Gmail o Google Workspace (mismo servidor), SMTP con SSL desde el
    // inicio (smtps) en el 465. No se edita desde el panel: allí solo van remitente, contraseña y nombre.
    'correo_gmail' => [
        'servidor' => 'smtp.gmail.com',
        'puerto' => 465,
    ],

    // Sectores de la pantalla, en el orden en que se pintan. El sector `integraciones` se retiró junto con WhatsApp
    // (ADR 0086): un sector nuevo se agrega aquí cuando tenga claves en el catálogo.
    'grupos' => ['mapas', 'correo', 'oleadas'],

];
