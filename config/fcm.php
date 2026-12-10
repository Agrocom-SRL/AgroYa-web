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

    // Alarma de nueva solicitud (ADR 0068): `false` envía `notification` + `data` (la entrega la hace el sistema, es lo
    // más fiable); `true` envía solo `data` en Android para que la app arme la notificación de pantalla completa.
    'alarma_solo_datos' => (bool) env('FCM_ALARMA_SOLO_DATOS', false),
];
