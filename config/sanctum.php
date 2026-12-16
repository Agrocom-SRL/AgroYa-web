<?php

/*
|--------------------------------------------------------------------------
| Sanctum — token por dispositivo para las apps de campo (HU-03)
|--------------------------------------------------------------------------
|
| Sanctum se usa acá en su modo más chico: tokens de API para
| `agroya` (ADR 0008). NO se usa el modo SPA con cookies de sesión —
| el panel es Laravel full-stack con Blade (ADR 0002), no una SPA,
| así que nada de este sistema necesita `/sanctum/csrf-cookie` ni el
| middleware `EnsureFrontendRequestsAreStateful`.
|
| Solo se declaran las claves que cambian respecto del default del paquete;
| el resto se resuelve por `mergeConfigFrom`.
|
*/

return [

    /*
    | Guards de sesión que Sanctum consulta ANTES de mirar el bearer token.
    |
    | Vacío a propósito. El default del paquete es `['web']`: con eso, un
    | request a `/api/*` hecho desde un navegador con la sesión del panel
    | abierta quedaría autenticado por esa cookie, sin token de dispositivo —
    | exactamente lo que el ADR 0008 prohíbe ("ningún middleware ni guard se
    | comparte entre ambos archivos de rutas"). Con la lista vacía, la API de
    | campo autentica ÚNICAMENTE por `Authorization: Bearer`.
    */
    'guard' => [],

    /*
    | Sanctum no caduca los tokens por su fecha de emisión (`null`): la sesión
    | vence por inactividad (ADR 0087). Cada uso del token corre su
    | `expires_at` a `ahora + inactividad_minutos`; un token que pasa ese plazo
    | sin usarse vence. La sesión se cierra también al cerrar sesión, al
    | eliminar la cuenta o al revocarla desde el panel.
    */
    'expiration' => null,

    /*
    | Minutos sin uso tras los que vence el token de dispositivo (ADR 0087).
    | Por defecto 129600 (90 días). Se ajusta con `SANCTUM_INACTIVIDAD_MINUTOS`.
    */
    'inactividad_minutos' => is_numeric(env('SANCTUM_INACTIVIDAD_MINUTOS', 129600)) ? max(1, (int) env('SANCTUM_INACTIVIDAD_MINUTOS', 129600)) : 129600,

    /*
    | Prefijo de los tokens emitidos. Un prefijo reconocible permite que los
    | escáneres de secretos (GitHub, GitLab) detecten un token filtrado en un
    | repositorio y avisen. Vacío por default para no invalidar tokens ya
    | emitidos al activarlo.
    */
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    /*
    | Ruta `/sanctum/csrf-cookie`: solo la necesita el modo SPA, que este
    | proyecto no usa. Apagada para no publicar un endpoint sin consumidor.
    */
    'routes' => false,

    /*
    | Registro automático de `last_used_at` por parte de Sanctum: apagado, y
    | reemplazado por un listener propio en `SeguridadServiceProvider`.
    |
    | Sanctum lo escribe con un `save()` normal, que dispara los eventos de
    | Eloquent y con ellos el trait `RegistraAutoria` (ADR 0007), que llama a
    | `Auth::id()`. Dentro de `/api/*` el guard por defecto es `sanctum`, que
    | en ese momento TODAVÍA está resolviendo el usuario: pedirle el id lo
    | hace re-entrar, volver a buscar el token, volver a escribir
    | `last_used_at`... hasta agotar la memoria en el primer request de cada
    | token. El listener propio lo escribe con `saveQuietly()`, que además es
    | lo correcto en sí: usar la app no es una edición del token, y no debe
    | reescribir `updated_by` (que dice quién lo emitió o revocó).
    */
    'last_used_at' => false,

];
