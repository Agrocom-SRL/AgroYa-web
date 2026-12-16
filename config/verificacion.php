<?php

use App\Dominios\Seguridad\Infraestructura\Whatsapp\EnviadorWhatsappPlantilla;

/*
 * Códigos de un solo uso de las cuentas de app (ADR 0046, puntos 27 a 31): verificar el teléfono,
 * recuperar el acceso, cambiar la contraseña o el teléfono y eliminar la cuenta.
 */
return [
    'codigo' => [
        'longitud' => 6,
        'vigencia_minutos' => (int) env('VERIFICACION_VIGENCIA_MINUTOS', 10),
        'intentos' => 5,
        'envios_por_hora' => 3,
        'envios_por_dia' => 10,
        // Espera mínima entre dos códigos por el mismo canal de la misma cuenta (responde 429 con Retry-After).
        'intervalo_reenvio_segundos' => (int) env('VERIFICACION_INTERVALO_REENVIO', 30),
    ],

    /*
     * Código fijo `000000` para las pruebas y los simuladores. Solo se respeta con APP_ENV `local` o
     * `testing`: en cualquier otro entorno se ignora (ver `CodigosDeVerificacion::modoDeDesarrollo()`).
     */
    'modo_desarrollo' => (bool) env('VERIFICACION_MODO_DESARROLLO', false),

    /*
     * Adaptadores de los canales que salen por un proveedor externo. Cada uno es una clase que implementa
     * `App\Dominios\Seguridad\Contratos\EnviadorDeCodigo` y enchufa la función de envío que ya usa el
     * panel (WhatsApp Business). Sin adaptador, el canal responde `503 canal_no_disponible`.
     */
    'canales' => [
        'whatsapp' => ['adaptador' => env('VERIFICACION_WHATSAPP_ADAPTADOR', EnviadorWhatsappPlantilla::class)],
        'sms' => ['adaptador' => env('VERIFICACION_SMS_ADAPTADOR')],
    ],

    /*
     * Selfie de la verificación de identidad (ADR 0046, punto 14): la app informa cuándo la tomó con la cámara y el servidor no
     * acepta una captura más vieja que esto. No prueba el origen de la imagen: el control real es la revisión humana.
     */
    'selfie' => [
        'maxima_antiguedad_minutos' => (int) env('VERIFICACION_SELFIE_MINUTOS', 10),
    ],

    /*
     * Bloqueo temporal del login (ADR 0046, punto 31): la contraseña es corta, así que los fallos cuentan
     * por identificador (exista o no la cuenta) y por IP.
     */
    'login' => [
        'ventana_minutos' => 15,
        'fallos_por_identificador' => 10,
        'fallos_por_ip' => 30,
    ],

    /*
     * WhatsApp Business: el código de verificación se envía con una plantilla de autenticación por la Cloud API de
     * Meta (ADR 0082). La verificación «a la inversa» del ADR 0071 se retiró: el webhook de Meta no se usa.
     */
    'whatsapp' => [
        // Identificador del número que envía y token de acceso de la Graph API. Sin ellos el canal responde 503.
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        // Plantilla de autenticación aprobada por Meta que lleva el código de 6 dígitos (ADR 0082).
        'plantilla_nombre' => env('WHATSAPP_PLANTILLA_NOMBRE'),
        'plantilla_idioma' => env('WHATSAPP_PLANTILLA_IDIOMA', 'es'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        'vigencia_minutos' => (int) env('VERIFICACION_WHATSAPP_VIGENCIA_MINUTOS', 10),
        // Vida del token que la app entrega al registrar (un solo uso).
        'token_vigencia_minutos' => (int) env('VERIFICACION_TOKEN_VIGENCIA_MINUTOS', 30),
        // Dejar de ser útil: pasado este plazo desde que venció, la limpieza borra el teléfono y los hashes.
        'retencion_horas' => 24,
    ],

    /*
     * Si el registro (`POST /api/clientes/registro` y `/api/proveedores/registro`) exige `token_de_verificacion`. En
     * falso (por defecto, mientras haya apps publicadas que no lo envían) sin token se crea la cuenta sin verificar,
     * como antes. Pasar a verdadero al publicar la app nueva: ADR 0071.
     */
    /*
     * Interruptor del acceso por celular con código de WhatsApp (ADR 0082). Apagado por defecto: mientras lo esté,
     * el registro y el ingreso siguen como hoy. Lo lee `AccesoPorCelularActivo`.
     */
    'celular' => [
        'activo' => (bool) env('VERIFICACION_CELULAR_ACTIVO', false),
    ],

    /*
     * Solo desarrollo: con APP_ENV `local` y WhatsApp (o SMS) sin configurar, el código va por correo a `destinatario` con
     * el mailer `codigo_local` de `config/mail.php`, siempre a Mailpit (http://localhost:8025) aunque el panel tenga un
     * SMTP real cargado. Fuera de `local` se ignora aunque esté en verdadero.
     */
    'correo_local' => [
        'activo' => (bool) env('VERIFICACION_CODIGO_POR_CORREO_LOCAL', false),
        'destinatario' => env('VERIFICACION_CODIGO_CORREO_LOCAL_DESTINATARIO', 'codigos@agroya.local'),
    ],

    'telefono_obligatoria_en_registro' => (bool) env('VERIFICACION_TELEFONO_OBLIGATORIA', false),
];
