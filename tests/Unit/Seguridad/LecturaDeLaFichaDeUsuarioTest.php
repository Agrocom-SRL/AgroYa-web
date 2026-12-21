<?php

use App\Dominios\Seguridad\Aplicacion\ObtenerAceptacionesDeUsuario;
use App\Dominios\Seguridad\Aplicacion\ObtenerEliminacionDeUsuario;
use App\Dominios\Seguridad\Aplicacion\ObtenerSesionesDeUsuario;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Los tres contratos de lectura de Seguridad para la ficha del panel (ADR 0096 F6): sesiones de dispositivo, términos
 * aceptados y estado de eliminación. Contra el esquema real de `sec_tokens_dispositivo`, `sec_aceptaciones` y
 * `sec_eliminaciones`, en SQLite.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sec_aceptaciones_table',
        'create_sec_eliminaciones_table',
    ]);
});

function ldfuCuenta(string $username): int
{
    return DB::table('sec_usuarios')->insertGetId([
        'name' => $username, 'username' => $username, 'password' => 'no-se-usa', 'type' => TipoUsuario::Cliente->value,
        'tipo_cuenta' => 'cliente', 'state' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function ldfuToken(int $usuarioId, ?string $nombre = 'Dispositivo', bool $revocado = false): int
{
    static $segundos = 0;
    $segundos++;
    // created_at distinto por fila: sin esto, varias altas en el mismo segundo empatan el orden.
    $ahora = now()->addSeconds($segundos);

    return DB::table('sec_tokens_dispositivo')->insertGetId([
        'usuario_id' => $usuarioId, 'rol_id' => DB::table('sec_roles')->insertGetId(['name' => 'r'.Str::random(6), 'description' => 'r', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]),
        'uuid_dispositivo' => (string) Str::uuid(), 'nombre_dispositivo' => $nombre, 'token' => hash('sha256', Str::random(40)),
        'created_at' => $ahora, 'updated_at' => $ahora, 'deleted_at' => $revocado ? $ahora : null,
    ]);
}

// --- ObtenerSesionesDeUsuario --------------------------------------------------------------

test('vivasDelUsuario trae solo las sesiones vivas de ese usuario, de la más nueva a la más vieja', function () {
    $ana = ldfuCuenta('ana');
    $beto = ldfuCuenta('beto');
    $primero = ldfuToken($ana, 'Primero');
    $segundo = ldfuToken($ana, 'Segundo');
    ldfuToken($ana, 'Revocado de Ana', revocado: true);
    ldfuToken($beto, 'De Beto');

    $vivas = app(ObtenerSesionesDeUsuario::class)->vivasDelUsuario($ana);

    expect($vivas)->toHaveCount(2)
        ->and(array_column($vivas, 'id'))->toBe([$segundo, $primero])
        ->and($vivas[0])->not->toHaveKey('plataforma');
});

test('revocadasDelUsuario trae solo las revocadas, con quién las revocó', function () {
    $ana = ldfuCuenta('ana');
    $vivo = ldfuToken($ana, 'Vivo');
    $revocado = ldfuToken($ana, 'Revocado', revocado: true);
    DB::table('sec_tokens_dispositivo')->where('id', $revocado)->update(['updated_by' => 99]);

    $revocadas = app(ObtenerSesionesDeUsuario::class)->revocadasDelUsuario($ana);

    expect($revocadas)->toHaveCount(1)
        ->and($revocadas[0]['id'])->toBe($revocado)
        ->and($revocadas[0]['deleted_by'])->toBe(99);
});

test('revocar exige que el token sea de ese usuario: uno ajeno no se toca y lanza ModelNotFoundException', function () {
    $ana = ldfuCuenta('ana');
    $beto = ldfuCuenta('beto');
    $tokenDeAna = ldfuToken($ana, 'De Ana');

    expect(fn () => app(ObtenerSesionesDeUsuario::class)->revocar($tokenDeAna, $beto, 1))->toThrow(ModelNotFoundException::class);
    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenDeAna)->value('deleted_at'))->toBeNull();
});

test('revocar borra lógico, nunca físico, dejando quién lo hizo', function () {
    $ana = ldfuCuenta('ana');
    $tokenId = ldfuToken($ana, 'De Ana');

    app(ObtenerSesionesDeUsuario::class)->revocar($tokenId, $ana, 77);

    $fila = DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->first();
    expect($fila)->not->toBeNull()
        ->and($fila->deleted_at)->not->toBeNull()
        ->and((int) $fila->updated_by)->toBe(77);
});

test('revocar dos veces la misma sesión no es un error', function () {
    $ana = ldfuCuenta('ana');
    $tokenId = ldfuToken($ana, 'De Ana');

    app(ObtenerSesionesDeUsuario::class)->revocar($tokenId, $ana, 77);
    app(ObtenerSesionesDeUsuario::class)->revocar($tokenId, $ana, 88);

    expect(DB::table('plt_bitacoras')->where('tabla', 'sec_tokens_dispositivo')->where('registro_id', $tokenId)->count())->toBe(1);
});

// --- ObtenerAceptacionesDeUsuario -----------------------------------------------------------

test('delUsuario trae solo las aceptaciones de ese usuario, ordenadas por documento', function () {
    $ana = ldfuCuenta('ana');
    $beto = ldfuCuenta('beto');
    DB::table('sec_aceptaciones')->insert([
        ['usuario_id' => $ana, 'documento' => 'privacidad', 'version' => '1.0', 'aceptado_en' => now(), 'app' => 'cliente', 'created_at' => now(), 'updated_at' => now()],
        ['usuario_id' => $ana, 'documento' => 'terminos', 'version' => '2.0', 'aceptado_en' => now(), 'app' => 'cliente', 'created_at' => now(), 'updated_at' => now()],
        ['usuario_id' => $beto, 'documento' => 'terminos', 'version' => '1.0', 'aceptado_en' => now(), 'app' => 'cliente', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $aceptaciones = app(ObtenerAceptacionesDeUsuario::class)->delUsuario($ana);

    expect($aceptaciones)->toHaveCount(2)
        ->and(array_column($aceptaciones, 'documento'))->toBe(['privacidad', 'terminos']);
});

// --- ObtenerEliminacionDeUsuario ------------------------------------------------------------

function ldfuEliminacion(int $usuarioId, string $estado): void
{
    DB::table('sec_eliminaciones')->insert([
        'usuario_id' => $usuarioId, 'tipo_cuenta' => 'cliente', 'origen' => 'app', 'estado' => $estado,
        'solicitada_en' => now(), 'ejecutar_desde' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('delUsuario trae una eliminación solicitada', function () {
    $ana = ldfuCuenta('ana');
    ldfuEliminacion($ana, 'solicitada');

    expect(app(ObtenerEliminacionDeUsuario::class)->delUsuario($ana))->not->toBeNull()
        ->and(app(ObtenerEliminacionDeUsuario::class)->delUsuario($ana)['estado'])->toBe('solicitada');
});

test('delUsuario trae una eliminación pospuesta: el valor real del enum, no un typo', function () {
    $ana = ldfuCuenta('ana');
    ldfuEliminacion($ana, 'pospuesta');

    expect(app(ObtenerEliminacionDeUsuario::class)->delUsuario($ana)['estado'])->toBe('pospuesta');
});

test('delUsuario no trae una eliminación cancelada ni una ejecutada: no son vigentes', function () {
    $ana = ldfuCuenta('ana');
    ldfuEliminacion($ana, 'cancelada');

    expect(app(ObtenerEliminacionDeUsuario::class)->delUsuario($ana))->toBeNull();

    DB::table('sec_eliminaciones')->where('usuario_id', $ana)->delete();
    ldfuEliminacion($ana, 'ejecutada');

    expect(app(ObtenerEliminacionDeUsuario::class)->delUsuario($ana))->toBeNull();
});

test('delUsuario sin ninguna solicitud devuelve null', function () {
    expect(app(ObtenerEliminacionDeUsuario::class)->delUsuario(ldfuCuenta('ana')))->toBeNull();
});
