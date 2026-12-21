<?php

use App\Dominios\Seguridad\Aplicacion\PreferenciasDeApp;
use App\Dominios\Seguridad\Dominio\TemaPreferencia;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Tema e idioma de la app en el servidor (ADR 0099 §C): sin nada guardado rigen `claro` y `es`, lo no enviado se conserva y
 * cada cuenta toca solo lo suyo.
 */

uses(TestCase::class);

function ppaCuenta(): int
{
    static $secuencia = 0;
    $secuencia++;

    return DB::table('sec_usuarios')->insertGetId([
        'name' => "Cuenta {$secuencia}", 'username' => "ppa.{$secuencia}", 'password' => 'no-se-usa',
        'type' => TipoUsuario::Interno->value, 'state' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table']);
});

test('sin nada guardado el tema es claro y el idioma es', function () {
    expect(app(PreferenciasDeApp::class)->de(ppaCuenta()))->toBe(['tema' => 'claro', 'idioma' => 'es']);
});

test('guardar el tema conserva el idioma, y guardar sin nada conserva todo', function () {
    $cuenta = ppaCuenta();
    $preferencias = app(PreferenciasDeApp::class);

    expect($preferencias->guardar($cuenta, TemaPreferencia::Oscuro, null))->toBe(['tema' => 'oscuro', 'idioma' => 'es'])
        ->and($preferencias->guardar($cuenta, null, null))->toBe(['tema' => 'oscuro', 'idioma' => 'es'])
        ->and(DB::table('sec_usuario_preferencias')->where('usuario_id', $cuenta)->count())->toBe(1);
});

test('lo que guarda una cuenta no cambia la preferencia de otra', function () {
    $ana = ppaCuenta();
    $beto = ppaCuenta();
    $preferencias = app(PreferenciasDeApp::class);
    $preferencias->guardar($beto, TemaPreferencia::Claro, 'es');

    $preferencias->guardar($ana, TemaPreferencia::Oscuro, null);

    expect($preferencias->de($beto))->toBe(['tema' => 'claro', 'idioma' => 'es'])
        ->and($preferencias->de($ana))->toBe(['tema' => 'oscuro', 'idioma' => 'es']);
});
