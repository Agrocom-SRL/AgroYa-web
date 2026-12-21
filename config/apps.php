<?php

/*
|--------------------------------------------------------------------------
| Versión mínima y recomendada de las apps (ADR 0099, paso 1)
|--------------------------------------------------------------------------
|
| Valores de respaldo por app (`cliente`, `operador`) y plataforma (`android`, `ios`). Panel › Configuración,
| grupo `apps`, los reemplaza (`plt_configuraciones`). Son cadenas SemVer `x.y.z`. Bajo la `minima` el servidor
| responde `426 actualizacion_requerida` (actualización forzada, sin periodo de compatibilidad: el producto
| está en beta); bajo la `recomendada` la app solo invita a actualizar.
|
*/

$tienda = static fn (string $android, string $ios): array => [
    'android' => ['minima' => '1.0.0', 'recomendada' => '1.0.0', 'url_tienda' => $android],
    'ios' => ['minima' => '1.0.0', 'recomendada' => '1.0.0', 'url_tienda' => $ios],
];

return [
    'cliente' => $tienda(
        'https://play.google.com/store/apps/details?id=com.agrocom.agroya.cliente',
        'https://apps.apple.com/app/agroya',
    ),
    'operador' => $tienda(
        'https://play.google.com/store/apps/details?id=com.agrocom.agroya.operador',
        'https://apps.apple.com/app/agroya-operador',
    ),
];
