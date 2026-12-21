<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\MarcarRutaObsoleta;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/*
 * ADR 0100, puntos E.2/E.3 y fase F-D: los adaptadores obsoletos de `/api/proveedores/documentos*` siguen
 * respondiendo igual, pero con `Deprecation`/`Link` hacia su sucesora. Sin `Sunset`: no hay fecha de retiro
 * todavía (depende de la versión mínima de la app, no de un calendario).
 */

test('agrega Deprecation y Link hacia la ruta sucesora, sin tocar la respuesta', function () {
    $middleware = new MarcarRutaObsoleta;
    $respuestaOriginal = new Response(['data' => []], 200);

    $respuesta = $middleware->handle(Request::create('/api/proveedores/documentos'), fn () => $respuestaOriginal, '/api/verificacion');

    expect($respuesta->headers->get('Deprecation'))->toBe('true')
        ->and($respuesta->headers->get('Link'))->toBe('</api/verificacion>; rel="successor-version"')
        ->and($respuesta->headers->has('Sunset'))->toBeFalse()
        ->and($respuesta->getContent())->toBe($respuestaOriginal->getContent());
});

test('la ruta sucesora de cada adaptador es la que de verdad la reemplaza', function (string $sucesora) {
    $middleware = new MarcarRutaObsoleta;

    $respuesta = $middleware->handle(Request::create('/'), fn () => new Response('', 200), $sucesora);

    expect($respuesta->headers->get('Link'))->toBe("<{$sucesora}>; rel=\"successor-version\"");
})->with([
    'listar y resumen' => ['/api/verificacion'],
    'cargar' => ['/api/verificacion/documentos'],
    'anular' => ['/api/verificacion/documentos/{id}'],
]);
