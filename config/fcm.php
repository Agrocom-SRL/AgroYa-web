<?php

/*
|--------------------------------------------------------------------------
| Notificaciones push con Firebase Cloud Messaging (ADR 0059)
|--------------------------------------------------------------------------
|
| La credencial es una cuenta de servicio de Firebase y vive SOLO en el entorno:
| `FIREBASE_CREDENTIALS` es la ruta de un archivo fuera del repositorio o el
| propio JSON en una variable. Sin ella el envío es un no-op registrado.
| Nunca va a git, a logs ni a reportes de error.
*/

return [
    'credenciales' => env('FIREBASE_CREDENTIALS'),

    // Opcional: por defecto se toma el `project_id` de la credencial.
    'proyecto' => env('FIREBASE_PROJECT_ID'),

    // Segundos de espera por llamada a Google (token OAuth y envío).
    'timeout' => (int) env('FCM_TIMEOUT', 5),

    // Reintentos ante 429/5xx/red (además del primer intento) y espera entre ellos en milisegundos.
    'reintentos' => (int) env('FCM_REINTENTOS', 2),
    'espera_ms' => (int) env('FCM_ESPERA_MS', 300),

    // Vida del mensaje si el aparato está sin red (segundos): pasado el plazo, el aviso solo vive en la campana.
    'ttl' => (int) env('FCM_TTL', 86400),

    // true: el envío corre al terminar la respuesta HTTP (o al final del comando), sin demorar a quien disparó el hecho
    // y sin depender de la cola. Las pruebas lo apagan para verificar el envío en el acto.
    'despues_de_respuesta' => (bool) env('FCM_DESPUES_DE_RESPUESTA', true),
];
