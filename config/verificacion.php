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
     * Verificación inversa del teléfono por WhatsApp (ADR 0071): la persona envía un código desde su número al de la
     * empresa y el webhook de la Cloud API de Meta comprueba el remitente. Recibir el mensaje no tiene costo; la
     * respuesta por WhatsApp es opcional y Meta la cobra como mensaje de servicio por encima de 1.000 al mes. La
     * puesta en marcha y los costos están en ese ADR.
     */
    'whatsapp' => [
        // Número de la empresa que recibe el mensaje, en E.164 (`+591...`). Sin él la verificación responde 503.
        'numero_empresa' => env('WHATSAPP_VERIFICACION_NUMERO'),
        // Secreto de la app de Meta: firma (`X-Hub-Signature-256`) cada POST del webhook. Sin él se rechaza todo.
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        // Texto que se escribe en Meta al registrar el webhook (GET `hub.verify_token`).
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        // Para responder a la persona por la Graph API. Sin ellos no se responde (la verificación igual funciona).
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        // Plantilla de autenticación aprobada por Meta que lleva el código de 6 dígitos (ADR 0082). El nombre y
        // el id de la cuenta de WhatsApp Business (WABA) los da el administrador de WhatsApp de Meta.
        'waba_id' => env('WHATSAPP_WABA_ID'),
        'plantilla_nombre' => env('WHATSAPP_PLANTILLA_NOMBRE'),
        'plantilla_idioma' => env('WHATSAPP_PLANTILLA_IDIOMA', 'es'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        'vigencia_minutos' => (int) env('VERIFICACION_WHATSAPP_VIGENCIA_MINUTOS', 10),
        // Vida del token que la app entrega al registrar (un solo uso).
        'token_vigencia_minutos' => (int) env('VERIFICACION_TOKEN_VIGENCIA_MINUTOS', 30),
        // Mensajes con código que se atienden por remitente y hora; el resto se ignora sin responder.
        'mensajes_por_remitente_hora' => 10,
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

    'telefono_obligatoria_en_registro' => (bool) env('VERIFICACION_TELEFONO_OBLIGATORIA', false),
];
