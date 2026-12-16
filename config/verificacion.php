<?php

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
     * SMS por Firebase Phone Auth (ADR 0087, enmienda del paso 3): la app envía y valida el SMS con Firebase y la API solo
     * verifica el ID token (`POST /api/verificacion-celular/firebase`). El id del proyecto no es secreto y no hace falta
     * credencial de servicio. `antiguedad_maxima_minutos`: cuánto puede tener el ingreso a Firebase (`auth_time`).
     * `verificador_falso`: solo `local` y `testing`, acepta `prueba:+591XXXXXXXX` sin red; fuera de ahí se ignora.
     */
    'firebase' => [
        'proyecto' => env('FIREBASE_PROJECT_ID') ?: 'agroya-b37c8',
        'antiguedad_maxima_minutos' => (int) env('FIREBASE_ANTIGUEDAD_MAXIMA_MINUTOS', 10),
        'verificador_falso' => (bool) env('FIREBASE_VERIFICADOR_FALSO', false),
    ],

    /*
     * Punto de extensión del SMS de un código propio: una clase que implementa
     * `App\Dominios\Seguridad\Contratos\EnviadorDeCodigo`. Sin uso desde que el celular se verifica con Firebase
     * (ADR 0087, paso 3): sin adaptador, un código por SMS responde `503 canal_no_disponible`.
     */
    'canales' => [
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
     * Si el registro (`POST /api/clientes/registro` y `/api/proveedores/registro`) exige `token_de_verificacion`. En
     * falso (por defecto, mientras haya apps publicadas que no lo envían) sin token se crea la cuenta sin verificar,
     * como antes. Pasar a verdadero al publicar la app nueva: ADR 0071.
     */
    /*
     * Acceso sin contraseña con código de un solo uso (ADR 0086, que reemplaza al 0082). `activo` es el interruptor
     * que lee `AccesoPorCelularActivo`: apagado, las rutas responden `503 canal_no_disponible`.
     */
    'celular' => [
        'activo' => (bool) env('VERIFICACION_CELULAR_ACTIVO', false),
        'vigencia_minutos' => (int) env('VERIFICACION_CELULAR_VIGENCIA_MINUTOS', 10),
        // Vida del token que la app entrega al registrar o entrar (un solo uso).
        'token_vigencia_minutos' => (int) env('VERIFICACION_TOKEN_VIGENCIA_MINUTOS', 30),
        // Pasado este plazo desde que venció, la limpieza borra el destino y los hashes.
        'retencion_horas' => 24,
    ],

    /*
     * Solo desarrollo: con APP_ENV `local` y el SMS sin configurar, el código va por correo a `destinatario` con
     * el mailer `codigo_local` de `config/mail.php`, siempre a Mailpit (http://localhost:8025) aunque el panel tenga un
     * SMTP real cargado. Fuera de `local` se ignora aunque esté en verdadero.
     */
    'correo_local' => [
        'activo' => (bool) env('VERIFICACION_CODIGO_POR_CORREO_LOCAL', false),
        'destinatario' => env('VERIFICACION_CODIGO_CORREO_LOCAL_DESTINATARIO', 'codigos@agroya.local'),
    ],

    'telefono_obligatoria_en_registro' => (bool) env('VERIFICACION_TELEFONO_OBLIGATORIA', false),
];
