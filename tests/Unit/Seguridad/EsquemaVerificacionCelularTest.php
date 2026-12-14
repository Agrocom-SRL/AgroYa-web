<?php

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Esquema de la verificación del celular por código (ADR 0082): las columnas nuevas conviven con las filas del flujo inverso (ADR 0071).
 */

uses(TestCase::class);

function esquemaVerificacionMundo(): void
{
    Esquema::migrar(['create_sec_usuarios_table', 'create_sec_verificaciones_telefono_table', 'agrega_columnas_de_codigo_a_sec_verificaciones_telefono']);
    DB::table('sec_verificaciones_telefono')->delete();
}

it('agrega las columnas de la verificación por código', function () {
    esquemaVerificacionMundo();

    foreach (['app', 'intentos', 'enviada_en', 'reenviar_en', 'canal'] as $columna) {
        expect(Schema::hasColumn('sec_verificaciones_telefono', $columna))->toBeTrue($columna);
    }
});

it('una fila del flujo inverso sigue siendo válida sin app y con cero intentos', function () {
    esquemaVerificacionMundo();

    $fila = SecVerificacionDeTelefono::create([
        'uuid' => (string) str()->uuid(), 'telefono' => '+59170000000', 'codigo_hash' => str_repeat('a', 64), 'vence_en' => now()->addMinutes(10),
    ])->refresh();

    expect($fila->app)->toBeNull()
        ->and($fila->intentos)->toBe(0)
        ->and($fila->enviada_en)->toBeNull()
        ->and($fila->reenviar_en)->toBeNull()
        ->and($fila->canal)->toBeNull();
});

it('guarda la app, el canal y los tiempos del envío', function () {
    esquemaVerificacionMundo();

    $fila = SecVerificacionDeTelefono::create([
        'uuid' => (string) str()->uuid(), 'telefono' => '+59170000001', 'codigo_hash' => str_repeat('b', 64), 'vence_en' => now()->addMinutes(10),
        'app' => 'proveedor', 'intentos' => 2, 'enviada_en' => now(), 'reenviar_en' => now()->addSeconds(30), 'canal' => 'whatsapp',
    ])->refresh();

    expect($fila->app)->toBe('proveedor')
        ->and($fila->intentos)->toBe(2)
        ->and($fila->enviada_en)->not->toBeNull()
        ->and($fila->reenviar_en->greaterThan($fila->enviada_en))->toBeTrue()
        ->and($fila->canal)->toBe('whatsapp');
});
