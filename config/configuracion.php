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
    | El sector `integraciones` nace vacío a propósito (ver abajo): no se
    | inventan integraciones que nadie pidió.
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
        // del panel). Sin fila en la base, el sistema sigue enviando con lo que ya
        // está en `.env` (Mailpit en desarrollo, `config/mail.php`). Con `correo.host`
        // en la base, la base manda en todo el grupo (`ConfiguracionDeCorreo`).
        // `proveedor` y `cifrado` son selectores: `opciones` son los únicos valores
        // aceptados (la validación sale de acá). El valor de `password` es una
        // contraseña de aplicación: secreto, cifrado en reposo y nunca se muestra.
        'correo.proveedor' => [
            'grupo' => 'correo',
            'es_secreto' => false,
            'respaldo' => null,
            'tipo' => 'select',
            'opciones' => ['gmail', 'outlook', 'otro'],
            'predeterminado' => 'gmail',
        ],
        'correo.host' => [
            'grupo' => 'correo',
            'formato' => 'corto',
            'es_secreto' => false,
            'respaldo' => 'mail.mailers.smtp.host',
        ],
        'correo.puerto' => [
            'grupo' => 'correo',
            'formato' => 'corto',
            'es_secreto' => false,
            'respaldo' => 'mail.mailers.smtp.port',
        ],
        'correo.cifrado' => [
            'grupo' => 'correo',
            'es_secreto' => false,
            'respaldo' => null,
            'tipo' => 'select',
            'opciones' => ['tls', 'ssl', 'ninguno'],
            'predeterminado' => 'tls',
        ],
        'correo.usuario' => [
            'grupo' => 'correo',
            'es_secreto' => false,
            'respaldo' => 'mail.mailers.smtp.username',
        ],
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

        // WhatsApp Business (verificación inversa del teléfono, ADR 0071). Sin fila en la base
        // responde la variable `WHATSAPP_*` del `.env` (`config/verificacion.php`). Los secretos
        // (token, secreto de la app y token de verificación del webhook) nunca se muestran.
        'integraciones.whatsapp_numero' => [
            'grupo' => 'integraciones',
            'formato' => 'corto',
            'es_secreto' => false,
            'respaldo' => 'verificacion.whatsapp.numero_empresa',
        ],
        'integraciones.whatsapp_phone_number_id' => [
            'grupo' => 'integraciones',
            'formato' => 'corto',
            'es_secreto' => false,
            'respaldo' => 'verificacion.whatsapp.phone_number_id',
        ],
        'integraciones.whatsapp_waba_id' => [
            'grupo' => 'integraciones',
            'formato' => 'corto',
            'es_secreto' => false,
            'respaldo' => 'verificacion.whatsapp.waba_id',
        ],
        'integraciones.whatsapp_plantilla_nombre' => [
            'grupo' => 'integraciones',
            'formato' => 'corto',
            'es_secreto' => false,
            'respaldo' => 'verificacion.whatsapp.plantilla_nombre',
        ],
        'integraciones.whatsapp_plantilla_idioma' => [
            'grupo' => 'integraciones',
            'formato' => 'corto',
            'es_secreto' => false,
            'respaldo' => 'verificacion.whatsapp.plantilla_idioma',
        ],
        'integraciones.whatsapp_token' => [
            'grupo' => 'integraciones',
            'formato' => 'largo',
            'es_secreto' => true,
            'respaldo' => 'verificacion.whatsapp.token',
        ],
        'integraciones.whatsapp_app_secret' => [
            'grupo' => 'integraciones',
            'formato' => 'largo',
            'es_secreto' => true,
            'respaldo' => 'verificacion.whatsapp.app_secret',
        ],
        'integraciones.whatsapp_verify_token' => [
            'grupo' => 'integraciones',
            'formato' => 'largo',
            'es_secreto' => true,
            'respaldo' => 'verificacion.whatsapp.verify_token',
        ],
    ],

    // Presets de proveedor de correo: con Gmail u Outlook el servidor, el puerto y el cifrado salen
    // de acá y la persona no los ve; `otro` deja los campos libres. Gmail usa contraseña de aplicación.
    'proveedores_correo' => [
        'gmail' => ['host' => 'smtp.gmail.com', 'puerto' => '587', 'cifrado' => 'tls'],
        'outlook' => ['host' => 'smtp.office365.com', 'puerto' => '587', 'cifrado' => 'tls'],
        'otro' => ['host' => '', 'puerto' => '', 'cifrado' => 'tls'],
    ],

    // Sectores de la pantalla, en el orden en que se pintan. `integraciones`
    // sin ninguna clave en el catálogo de arriba: la pantalla lo muestra
    // vacío, "listo para crecer" (pedido explícito de la tarea 78).
    'grupos' => ['mapas', 'correo', 'integraciones'],

];
