<?php

/*
 * CORS de /api/* restringido al dominio propio (ADR 0085). Un navegador en
 * https://agroya.com.bo recibe la cabecera con su origen; uno en otro origen,
 * no: con un solo origen permitido, fruitcake/php-cors responde siempre ese
 * origen fijo (nunca el ajeno ni «*»), y el navegador bloquea la respuesta.
 * Las apps nativas no envían Origin y siguen igual que antes.
 */

use Illuminate\Support\Facades\Config;

/**
 * Evalúa config/cors.php con las variables dadas, sin tocar el resto del entorno.
 *
 * @param  array<string, string>  $variables
 * @return array<string, mixed>
 */
function corsConEntorno(array $variables): array
{
    $antes = [];
    foreach ($variables as $nombre => $valor) {
        $antes[$nombre] = [$_ENV[$nombre] ?? null, $_SERVER[$nombre] ?? null];
        $_ENV[$nombre] = $_SERVER[$nombre] = $valor;
    }

    try {
        return require base_path('config/cors.php');
    } finally {
        foreach ($antes as $nombre => [$env, $server]) {
            if ($env === null) {
                unset($_ENV[$nombre]);
            } else {
                $_ENV[$nombre] = $env;
            }
            if ($server === null) {
                unset($_SERVER[$nombre]);
            } else {
                $_SERVER[$nombre] = $server;
            }
        }
    }
}

beforeEach(function () {
    Config::set('cors', corsConEntorno([
        'CORS_ALLOWED_ORIGINS' => 'https://agroya.com.bo',
        'APP_URL' => 'https://agroya.com.bo',
    ]));
});

it('responde el preflight desde el dominio de producción con su origen', function () {
    $respuesta = test()->call('OPTIONS', '/api/catalogos/urgencia', server: [
        'HTTP_ORIGIN' => 'https://agroya.com.bo',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization, content-type',
    ]);

    $respuesta->assertNoContent();
    expect($respuesta->headers->get('Access-Control-Allow-Origin'))->toBe('https://agroya.com.bo')
        ->and(strtolower((string) $respuesta->headers->get('Access-Control-Allow-Headers')))->toContain('authorization')
        ->and($respuesta->headers->get('Access-Control-Max-Age'))->toBe('3600')
        ->and($respuesta->headers->has('Access-Control-Allow-Credentials'))->toBeFalse();
});

it('no autoriza el preflight desde otro origen', function () {
    $respuesta = test()->call('OPTIONS', '/api/catalogos/urgencia', server: [
        'HTTP_ORIGIN' => 'https://otro.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    expect($respuesta->headers->get('Access-Control-Allow-Origin'))->not->toBeIn(['https://otro.example', '*']);
});

it('no autoriza una petición real desde otro origen', function () {
    $respuesta = test()->getJson('/api/catalogos/urgencia', ['Origin' => 'https://otro.example']);

    expect($respuesta->headers->get('Access-Control-Allow-Origin'))->not->toBeIn(['https://otro.example', '*']);
});

it('atiende igual que antes a la app nativa, que no envía Origin', function () {
    $respuesta = test()->getJson('/api/catalogos/urgencia');

    $respuesta->assertOk();
    expect($respuesta->headers->get('Access-Control-Allow-Origin'))->not->toBe('*');
});

it('sin CORS_ALLOWED_ORIGINS permite solo el origen de APP_URL, sin ruta', function () {
    $cors = corsConEntorno(['CORS_ALLOWED_ORIGINS' => '', 'APP_URL' => 'http://localhost:8000/panel']);

    expect($cors['allowed_origins'])->toBe(['http://localhost:8000']);
});

it('acepta varios orígenes, descarta los inválidos y nunca deja el comodín', function () {
    $cors = corsConEntorno([
        'CORS_ALLOWED_ORIGINS' => ' https://agroya.com.bo/ , *, agroya.com.bo, http://localhost:5173',
        'APP_URL' => 'https://agroya.com.bo',
    ]);

    expect($cors['allowed_origins'])->toBe(['https://agroya.com.bo', 'http://localhost:5173'])
        ->and($cors['allowed_origins_patterns'])->toBe([])
        ->and($cors['paths'])->toBe(['api/*'])
        ->and($cors['supports_credentials'])->toBeFalse();
});

it('con varios orígenes no responde la cabecera a un origen que no está en la lista', function () {
    Config::set('cors', corsConEntorno([
        'CORS_ALLOWED_ORIGINS' => 'https://agroya.com.bo,http://localhost:5173',
        'APP_URL' => 'https://agroya.com.bo',
    ]));

    $ajeno = test()->call('OPTIONS', '/api/catalogos/urgencia', server: [
        'HTTP_ORIGIN' => 'https://otro.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);
    $propio = test()->call('OPTIONS', '/api/catalogos/urgencia', server: [
        'HTTP_ORIGIN' => 'http://localhost:5173',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    expect($ajeno->headers->has('Access-Control-Allow-Origin'))->toBeFalse()
        ->and($propio->headers->get('Access-Control-Allow-Origin'))->toBe('http://localhost:5173');
});
