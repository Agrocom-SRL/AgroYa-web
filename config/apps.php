<?php

/*
|--------------------------------------------------------------------------
| Versión mínima y recomendada de las apps (ADR 0099, paso 1, y ADR 0106)
|--------------------------------------------------------------------------
|
| Valores por app (`cliente`, `operador`) y plataforma (`android`, `ios`), en SemVer `x.y.z`. Bajo la `minima` el
| servidor responde `426 actualizacion_requerida`; bajo la `recomendada` la app solo invita a actualizar. La mínima
| se cambia por entorno (`APPS_*_MINIMA`); vacía vale 1.0.0.
|
| `bloquear_sin_cabeceras` (apagado por defecto) trata como versión vieja a la app que no envía `X-App`,
| `X-App-Plataforma` ni `X-App-Version`: la 1.0.1 y anteriores. Se enciende solo cuando la versión nueva ya se puede
| descargar en las dos tiendas (docs/seguridad/despliegue.md, «Retirar versiones viejas de las apps»).
|
*/

return [
    'bloquear_sin_cabeceras' => (bool) env('APPS_BLOQUEAR_SIN_CABECERAS', false),

    'cliente' => [
        'android' => [
            'minima' => env('APPS_CLIENTE_ANDROID_MINIMA') ?: '1.0.0',
            'recomendada' => '1.0.0',
            'url_tienda' => 'https://play.google.com/store/apps/details?id=com.agrocom.agroya.cliente',
        ],
        'ios' => [
            'minima' => env('APPS_CLIENTE_IOS_MINIMA') ?: '1.0.0',
            'recomendada' => '1.0.0',
            'url_tienda' => 'https://apps.apple.com/app/agroya',
        ],
    ],

    'operador' => [
        'android' => [
            'minima' => env('APPS_OPERADOR_ANDROID_MINIMA') ?: '1.0.0',
            'recomendada' => '1.0.0',
            'url_tienda' => 'https://play.google.com/store/apps/details?id=com.agrocom.agroya.operador',
        ],
        'ios' => [
            'minima' => env('APPS_OPERADOR_IOS_MINIMA') ?: '1.0.0',
            'recomendada' => '1.0.0',
            'url_tienda' => 'https://apps.apple.com/app/agroya-operador',
        ],
    ],
];
