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

        // Versión mínima y recomendada de cada app y plataforma, y su enlace a la tienda (ADR 0099, paso 1).
        'apps.cliente_android_minima' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.cliente.android.minima'],
        'apps.cliente_android_recomendada' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.cliente.android.recomendada'],
        'apps.cliente_android_url_tienda' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'largo', 'respaldo' => 'apps.cliente.android.url_tienda'],
        'apps.cliente_ios_minima' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.cliente.ios.minima'],
        'apps.cliente_ios_recomendada' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.cliente.ios.recomendada'],
        'apps.cliente_ios_url_tienda' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'largo', 'respaldo' => 'apps.cliente.ios.url_tienda'],
        'apps.operador_android_minima' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.operador.android.minima'],
        'apps.operador_android_recomendada' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.operador.android.recomendada'],
        'apps.operador_android_url_tienda' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'largo', 'respaldo' => 'apps.operador.android.url_tienda'],
        'apps.operador_ios_minima' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.operador.ios.minima'],
        'apps.operador_ios_recomendada' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'apps.operador.ios.recomendada'],
        'apps.operador_ios_url_tienda' => ['grupo' => 'apps', 'es_secreto' => false, 'formato' => 'largo', 'respaldo' => 'apps.operador.ios.url_tienda'],

        // Oleadas de aviso de nuevas solicitudes (ADR 0099, B): cada cuántos minutos pasa al siguiente anillo, de cuántas cuentas es cada
        // anillo y tras cuántas horas sin respuesta un aviso pasa a «en visto».
        'oleadas.minutos_normal' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.minutos_normal'],
        'oleadas.minutos_urgente' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.minutos_urgente'],
        'oleadas.tamano_anillo' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.tamano_anillo'],
        'oleadas.horas_en_visto' => ['grupo' => 'oleadas', 'es_secreto' => false, 'formato' => 'corto', 'respaldo' => 'negociacion.oleadas.horas_en_visto'],
    ],

    // Conexión fija del correo saliente: Gmail o Google Workspace (mismo servidor), SMTP con SSL desde el
    // inicio (smtps) en el 465. No se edita desde el panel: allí solo van remitente, contraseña y nombre.
    'correo_gmail' => [
        'servidor' => 'smtp.gmail.com',
        'puerto' => 465,
    ],

    // Sectores de la pantalla, en el orden en que se pintan. El sector `integraciones` se retiró junto con WhatsApp
    // (ADR 0086): un sector nuevo se agrega aquí cuando tenga claves en el catálogo.
    'grupos' => ['mapas', 'correo', 'apps', 'oleadas'],

];
