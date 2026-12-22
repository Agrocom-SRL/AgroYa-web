<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CORS restringido al dominio propio (ADR 0085)
|--------------------------------------------------------------------------
|
| Sin este archivo regía el valor por defecto de Laravel: cualquier origen.
| Los clientes reales no lo necesitan: las apps Flutter son nativas (no envían
| `Origin`, CORS no les aplica) y el panel se sirve desde el mismo host que la
| API (ADR 0084). Solo un navegador en otro origen queda afuera.
|
| `CORS_ALLOWED_ORIGINS`: orígenes completos con esquema, separados por comas
| (p. ej. `https://app.agroya.com.bo`). Vacía, vale solo el origen de `APP_URL`
| (esquema, host y puerto, sin ruta). Nunca `*`.
|
| `/api/broadcasting/auth` entra por `api/*`. `/sanctum/csrf-cookie` no se
| expone: la API usa tokens Bearer y no el modo SPA (ver config/sanctum.php).
|
*/

$origenDe = static function (?string $url): ?string {
    $partes = parse_url((string) $url);
    if (! is_array($partes) || ! isset($partes['scheme'], $partes['host'])) {
        return null;
    }

    return strtolower($partes['scheme'].'://'.$partes['host'])
        .(isset($partes['port']) ? ':'.$partes['port'] : '');
};

$origenes = array_values(array_filter(array_map(
    static fn (string $origen): ?string => $origenDe(trim($origen)),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
)));

if ($origenes === []) {
    $origenes = array_filter([$origenDe((string) env('APP_URL', 'http://localhost'))]);
}

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_unique($origenes)),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => false,

];
