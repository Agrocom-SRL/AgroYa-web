<?php

use App\Dominios\Seguridad\Aplicacion\PreferenciasDeApp;
use App\Dominios\Seguridad\Dominio\TemaPreferencia;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Tema, idioma y canales del aviso de la app en el servidor (ADR 0099 §C y punto 5): sin nada guardado rigen `claro`,
 * `es` y los dos canales `true`, lo no enviado se conserva y cada cuenta toca solo lo suyo.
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

test('sin nada guardado el tema es claro, el idioma es y los dos canales suenan y vibran', function () {
    expect(app(PreferenciasDeApp::class)->de(ppaCuenta()))->toBe([
        'tema' => 'claro', 'idioma' => 'es', 'canales' => ['sonido' => true, 'vibracion' => true],
    ]);
});

test('guardar el tema conserva el idioma y los canales, y guardar sin nada conserva todo', function () {
    $cuenta = ppaCuenta();
    $preferencias = app(PreferenciasDeApp::class);

    $esperado = ['tema' => 'oscuro', 'idioma' => 'es', 'canales' => ['sonido' => true, 'vibracion' => true]];

    expect($preferencias->guardar($cuenta, TemaPreferencia::Oscuro, null))->toBe($esperado)
        ->and($preferencias->guardar($cuenta, null, null))->toBe($esperado)
        ->and(DB::table('sec_usuario_preferencias')->where('usuario_id', $cuenta)->count())->toBe(1);
});

test('guardar un canal parcial conserva el otro, y lo guardado se lee también por el contrato de Notificaciones', function () {
    $cuenta = ppaCuenta();
    $preferencias = app(PreferenciasDeApp::class);

    expect($preferencias->guardar($cuenta, null, null, ['sonido' => false]))
        ->toBe(['tema' => 'claro', 'idioma' => 'es', 'canales' => ['sonido' => false, 'vibracion' => true]]);

    expect($preferencias->guardar($cuenta, null, null, ['vibracion' => false]))
        ->toBe(['tema' => 'claro', 'idioma' => 'es', 'canales' => ['sonido' => false, 'vibracion' => false]]);

    expect($preferencias->canales($cuenta))->toBe(['sonido' => false, 'vibracion' => false]);
});

test('lo que guarda una cuenta no cambia la preferencia de otra', function () {
    $ana = ppaCuenta();
    $beto = ppaCuenta();
    $preferencias = app(PreferenciasDeApp::class);
    $preferencias->guardar($beto, TemaPreferencia::Claro, 'es', ['sonido' => false]);

    $preferencias->guardar($ana, TemaPreferencia::Oscuro, null);

    expect($preferencias->de($beto))->toBe(['tema' => 'claro', 'idioma' => 'es', 'canales' => ['sonido' => false, 'vibracion' => true]])
        ->and($preferencias->de($ana))->toBe(['tema' => 'oscuro', 'idioma' => 'es', 'canales' => ['sonido' => true, 'vibracion' => true]]);
});
