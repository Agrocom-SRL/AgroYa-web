<?php

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Seguridad\Aplicacion\AnonimizarCuentaDeSeguridad;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Lo que Seguridad deja de una cuenta eliminada y por cuánto (ADR 0047, punto 6, y enmienda del 2026-12-09): la persona
 * (documento, nombres, nacimiento) se anonimiza al ejecutar si no le queda otra cuenta viva; la bitácora redacta los
 * valores personales de la cuenta, de la persona y de lo que la cuenta escribió; la constancia de aceptación se borra a los
 * 36 meses de la ejecución.
 */

uses(TestCase::class);

function rteMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_personas_table',
        'create_sec_usuarios_table',
        'create_sec_tokens_dispositivo_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_codigos_verificacion_table',
        'create_sec_aceptaciones_table',
        'create_sec_eliminaciones_table',
    ]);

    foreach (['plt_bitacoras', 'sec_aceptaciones', 'sec_eliminaciones', 'sec_usuarios', 'sec_personas'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('sec_personas')->insert(['id' => 7, 'documento_tipo' => 'ci', 'documento_numero' => '4455667', 'nombres' => 'Luis', 'apellidos' => 'Antelo Rojas', 'fecha_nacimiento' => '1980-05-04', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('sec_usuarios')->insert([
        ['id' => 11, 'name' => 'Luis Antelo', 'username' => 'luis.antelo', 'password' => 'x', 'type' => 'externo', 'tipo_cuenta' => 'cliente', 'persona_id' => 7, 'email' => 'luis@correo.test', 'telefono' => '+59170012345', 'state' => true, 'mayoria_declarada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 12, 'name' => 'Luis Antelo', 'username' => 'luis.dron', 'password' => 'x', 'type' => 'externo', 'tipo_cuenta' => 'proveedor', 'persona_id' => 7, 'email' => 'luis.dron@correo.test', 'telefono' => '+59170012345', 'state' => true, 'mayoria_declarada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);
    DB::table('sec_aceptaciones')->insert(['id' => 3, 'usuario_id' => 11, 'documento' => 'privacidad', 'version' => '2026-4', 'aceptado_en' => $ahora, 'app' => 'cliente', 'uuid_dispositivo' => 'disp-1', 'created_at' => $ahora, 'updated_at' => $ahora]);

    DB::table('plt_bitacoras')->insert([
        ['usuario_id' => null, 'tabla' => 'sec_usuarios', 'registro_id' => 11, 'accion' => 'creado', 'antes' => null, 'despues' => json_encode(['name' => 'Luis Antelo', 'email' => 'luis@correo.test', 'tipo_cuenta' => 'cliente']), 'created_at' => $ahora],
        ['usuario_id' => null, 'tabla' => 'sec_personas', 'registro_id' => 7, 'accion' => 'creado', 'antes' => null, 'despues' => json_encode(['documento_numero' => '4455667', 'nombres' => 'Luis', 'documento_tipo' => 'ci']), 'created_at' => $ahora],
        ['usuario_id' => 11, 'tabla' => 'neg_ofertas', 'registro_id' => 90, 'accion' => 'actualizado', 'antes' => json_encode(['precio_ha' => '100.0000', 'nota' => 'Llámame al 70012345']), 'despues' => json_encode(['precio_ha' => '110.0000', 'nota' => null]), 'created_at' => $ahora],
        ['usuario_id' => 12, 'tabla' => 'neg_ofertas', 'registro_id' => 91, 'accion' => 'actualizado', 'antes' => json_encode(['nota' => 'De la otra cuenta']), 'despues' => null, 'created_at' => $ahora],
    ]);
}

function rteEjecutada(int $usuarioId, string $cuando): void
{
    DB::table('sec_eliminaciones')->insert(['usuario_id' => $usuarioId, 'tipo_cuenta' => 'cliente', 'origen' => 'app', 'estado' => 'ejecutada', 'solicitada_en' => $cuando, 'ejecutar_desde' => $cuando, 'ejecutada_en' => $cuando, 'created_at' => $cuando, 'updated_at' => $cuando]);
}

it('con otra cuenta viva de la misma persona, la persona se conserva; al eliminar la última, se anonimiza', function () {
    rteMundo();

    app(AnonimizarCuentaDeSeguridad::class)->ejecutar(11);
    rteEjecutada(11, now()->toDateTimeString());

    $persona = DB::table('sec_personas')->where('id', 7)->first();
    expect($persona->documento_numero)->toBe('4455667')->and($persona->nombres)->toBe('Luis');

    app(AnonimizarCuentaDeSeguridad::class)->ejecutar(12);

    $persona = DB::table('sec_personas')->where('id', 7)->first();
    expect($persona->documento_numero)->toBe('eliminada-7')
        ->and($persona->nombres)->toBe('Cuenta eliminada')
        ->and($persona->apellidos)->toBe('')
        ->and($persona->fecha_nacimiento)->toBeNull()
        ->and($persona->documento_tipo)->toBe('ci');
});

it('sin otra cuenta viva, la persona se anonimiza al ejecutar y es idempotente', function () {
    rteMundo();
    DB::table('sec_usuarios')->where('id', 12)->delete();

    app(AnonimizarCuentaDeSeguridad::class)->ejecutar(11);
    app(AnonimizarCuentaDeSeguridad::class)->ejecutar(11);

    expect(DB::table('sec_personas')->where('id', 7)->value('documento_numero'))->toBe('eliminada-7')
        ->and(DB::table('sec_personas')->where('id', 7)->value('fecha_nacimiento'))->toBeNull();
});

it('redacta en la bitácora los valores personales de la cuenta, de su persona, de su constancia y de lo que escribió; conserva quién, qué y cuándo', function () {
    rteMundo();
    DB::table('sec_usuarios')->where('id', 12)->delete();
    DB::table('plt_bitacoras')->insert(['usuario_id' => null, 'tabla' => 'sec_aceptaciones', 'registro_id' => 3, 'accion' => 'creado', 'antes' => null, 'despues' => json_encode(['uuid_dispositivo' => 'disp-1', 'version' => '2026-4']), 'created_at' => now()]);

    app(AnonimizarCuentaDeSeguridad::class)->ejecutar(11);

    $fila = fn (string $tabla, int $id) => DB::table('plt_bitacoras')->where('tabla', $tabla)->where('registro_id', $id)->first();
    $r = RedactarBitacora::REDACTADO;

    expect(json_decode($fila('sec_usuarios', 11)->despues, true))->toBe(['name' => $r, 'email' => $r, 'tipo_cuenta' => 'cliente'])
        ->and(json_decode($fila('sec_personas', 7)->despues, true))->toBe(['documento_numero' => $r, 'nombres' => $r, 'documento_tipo' => 'ci'])
        ->and(json_decode($fila('sec_aceptaciones', 3)->despues, true))->toBe(['uuid_dispositivo' => $r, 'version' => '2026-4'])
        ->and(json_decode($fila('neg_ofertas', 90)->antes, true))->toBe(['precio_ha' => '100.0000', 'nota' => $r])
        ->and(json_decode($fila('neg_ofertas', 90)->despues, true))->toBe(['precio_ha' => '110.0000', 'nota' => null])
        ->and($fila('neg_ofertas', 90)->usuario_id)->toBe(11)
        ->and($fila('neg_ofertas', 90)->accion)->toBe('actualizado')
        ->and(json_decode($fila('neg_ofertas', 91)->antes, true))->toBe(['nota' => 'De la otra cuenta']);
});

it('la constancia de aceptación se conserva sin el dispositivo y se borra a los 36 meses de la ejecución', function () {
    rteMundo();
    app(AnonimizarCuentaDeSeguridad::class)->ejecutar(11);
    rteEjecutada(11, now()->toDateTimeString());

    expect(DB::table('sec_aceptaciones')->where('usuario_id', 11)->value('uuid_dispositivo'))->toBeNull();

    $this->travel(35)->months();
    $this->artisan('cuentas:purgar-constancias')->assertSuccessful();
    expect(DB::table('sec_aceptaciones')->where('usuario_id', 11)->count())->toBe(1);

    $this->travel(1)->months();
    $this->travel(1)->days();
    $this->artisan('cuentas:purgar-constancias')->assertSuccessful();
    expect(DB::table('sec_aceptaciones')->where('usuario_id', 11)->count())->toBe(0)
        ->and(DB::table('sec_usuarios')->where('id', 11)->value('mayoria_declarada_en'))->toBeNull()
        ->and(DB::table('sec_usuarios')->where('id', 12)->value('mayoria_declarada_en'))->not->toBeNull();

    $evento = DB::table('plt_bitacoras')->where('tabla', 'sec_usuarios')->where('registro_id', 11)->where('accion', 'eliminado')->sole();
    expect(json_decode($evento->despues, true))->toBe(['purga' => 'constancias_de_aceptacion', 'motivo' => 'retencion_vencida', 'filas' => 1])
        ->and($evento->usuario_id)->toBeNull();

    $this->artisan('cuentas:purgar-constancias')->assertSuccessful();
    expect(DB::table('plt_bitacoras')->where('accion', 'eliminado')->count())->toBe(1);
});

it('la constancia de una cuenta viva no se toca', function () {
    rteMundo();

    $this->travel(40)->months();
    $this->artisan('cuentas:purgar-constancias')->assertSuccessful();

    expect(DB::table('sec_aceptaciones')->where('usuario_id', 11)->count())->toBe(1);
});
