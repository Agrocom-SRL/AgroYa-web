<?php

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUserRole;
use Database\Seeders\Catalogo\CatalogoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * `php artisan agroya:limpiar-base`: deja solo el panel, los roles, los catálogos, la
 * configuración y los datos de empresa/sitio público; borra el resto (excepción explícita y
 * deliberada a los invariantes 8 y 15 de CLAUDE.md, vigente solo mientras beta no tenga datos
 * reales). `--simular` no debe tocar nada.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('es');
    Storage::fake('local');
    config(['medios.disco' => 'local', 'proveedores.disco_documentos' => 'local']);

    $this->seed(CatalogoSeeder::class);

    $admin = SecUser::query()->create([
        'name' => 'Admin Plataforma', 'username' => 'admin.plataforma', 'email' => null, 'password' => 'Clave1234',
        'type' => TipoUsuario::Interno, 'tipo_cuenta' => TipoCuenta::Panel, 'persona_id' => null,
    ]);
    (new SecUserRole(['usuario_id' => $admin->id, 'rol_id' => SecRole::query()->where('name', 'administrador')->value('id')]))->save();
    $this->adminId = $admin->id;

    // Un dataset realista de prueba (cuentas, terrenos, solicitudes, ofertas, mensajes, dron con fotos).
    Artisan::call('agroya:demo', ['--clave' => 'ClaveDemo1234', '--no-interaction' => true]);
});

/** El nombre de la base configurada para la conexión de las pruebas (SQLite en memoria). */
function lbBaseDatos(): string
{
    return (string) config('database.connections.'.config('database.default').'.database');
}

it('--simular no toca nada', function () {
    $antes = DB::table('sec_usuarios')->count();
    $archivosAntes = Storage::disk('local')->allFiles();

    $codigo = Artisan::call('agroya:limpiar-base', ['--simular' => true, '--no-interaction' => true]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('neg_mensajes')
        ->and(DB::table('sec_usuarios')->count())->toBe($antes)
        ->and(Storage::disk('local')->allFiles())->toBe($archivosAntes);
});

it('se niega a correr con --no-interaction sin confirmación, y no toca nada', function () {
    $antes = DB::table('sec_usuarios')->count();

    $codigo = Artisan::call('agroya:limpiar-base', ['--no-interaction' => true]);

    expect($codigo)->toBe(1)
        ->and(DB::table('sec_usuarios')->count())->toBe($antes);
});

it('cancela si la confirmación escrita no coincide con el nombre de la base', function () {
    $antes = DB::table('sec_usuarios')->count();

    $this->artisan('agroya:limpiar-base')
        ->expectsQuestion(__('ui.consola.limpiar_base.confirmar', ['base' => lbBaseDatos()]), 'no-es-el-nombre')
        ->assertExitCode(1)
        ->run();

    expect(DB::table('sec_usuarios')->count())->toBe($antes);
});

it('borra las cuentas de app, los terrenos, las ofertas y los mensajes, y conserva el panel y los catálogos', function () {
    $baseDatos = lbBaseDatos();

    expect(DB::table('sol_departamentos')->count())->toBeGreaterThan(0)
        ->and(DB::table('neg_mensajes')->count())->toBeGreaterThan(0)
        ->and(Storage::disk('local')->allFiles())->not->toBe([]);

    $this->artisan('agroya:limpiar-base')
        ->expectsQuestion(__('ui.consola.limpiar_base.confirmar', ['base' => $baseDatos]), $baseDatos)
        ->assertExitCode(0)
        ->run();

    // El panel sigue intacto: el admin, su rol y los catálogos.
    expect(SecUser::query()->where('username', 'admin.plataforma')->exists())->toBeTrue()
        ->and(DB::table('sec_usuario_roles')->where('usuario_id', $this->adminId)->exists())->toBeTrue()
        ->and(DB::table('sec_roles')->where('name', 'administrador')->exists())->toBeTrue()
        ->and(DB::table('sol_departamentos')->count())->toBeGreaterThan(0)
        ->and(DB::table('sol_provincias')->count())->toBeGreaterThan(0)
        ->and(DB::table('sol_cultivos')->count())->toBeGreaterThan(0);

    // Las cuatro cuentas demo y todo lo que generaron, afuera.
    expect(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0)
        ->and(DB::table('sec_personas')->count())->toBe(0)
        ->and(DB::table('sol_terrenos')->count())->toBe(0)
        ->and(DB::table('sol_solicitudes_servicio')->count())->toBe(0)
        ->and(DB::table('neg_ofertas')->count())->toBe(0)
        ->and(DB::table('neg_mensajes')->count())->toBe(0)
        ->and(DB::table('prv_proveedores')->count())->toBe(0)
        ->and(DB::table('ver_documentos')->count())->toBe(0)
        ->and(DB::table('flo_drones')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    // `sec_usuario_roles` es la otra excepción de grano fino: el rol del admin sigue, los roles
    // transitorios de las cuatro cuentas de app (cliente/proveedor/operador) no.
    expect(DB::table('sec_usuario_roles')->where('usuario_id', $this->adminId)->exists())->toBeTrue()
        ->and(DB::table('sec_usuario_roles')->count())->toBe(1);
});

it('conserva los documentos legales con sus versiones y las cuentas de revisión de las tiendas', function () {
    $baseDatos = lbBaseDatos();
    DB::table('sec_cuentas_revision')->insert(['correo' => 'revision@ejemplo.com', 'app' => 'cliente', 'codigo' => 'cifrado', 'created_at' => now(), 'updated_at' => now()]);
    $documentos = DB::table('leg_documentos')->count();
    $versiones = DB::table('leg_versiones')->count();

    expect($versiones)->toBeGreaterThan(0);

    $this->artisan('agroya:limpiar-base')
        ->expectsQuestion(__('ui.consola.limpiar_base.confirmar', ['base' => $baseDatos]), $baseDatos)
        ->assertExitCode(0)
        ->run();

    expect(DB::table('leg_documentos')->count())->toBe($documentos)
        ->and(DB::table('leg_versiones')->count())->toBe($versiones)
        ->and(DB::table('sec_cuentas_revision')->count())->toBe(1);
});

it('borra las preferencias de las cuentas de app, también las eliminadas, y conserva las del panel', function () {
    // Sin claves foráneas activas esta prueba no demostraría nada.
    expect((int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys)->toBe(1);

    $baseDatos = lbBaseDatos();
    $appId = DB::table('sec_usuarios')->where('tipo_cuenta', 'cliente')->value('id');
    DB::table('sec_usuario_preferencias')->delete();
    DB::table('sec_usuario_preferencias')->insert([
        ['usuario_id' => $this->adminId, 'tema' => 'oscuro', 'deleted_at' => null],
        ['usuario_id' => $appId, 'tema' => 'oscuro', 'deleted_at' => null],
        ['usuario_id' => $appId, 'tema' => 'claro', 'deleted_at' => now()],
    ]);

    Artisan::call('agroya:limpiar-base', ['--simular' => true, '--no-interaction' => true]);
    $plan = Artisan::output();
    preg_match('/Se borrarían (\d+) fila\(s\) en (\d+) tabla\(s\)/u', $plan, $totales);

    expect($totales)->toHaveCount(3);

    // Lo que se borra de verdad es lo que anunció el plan.
    $this->artisan('agroya:limpiar-base')
        ->expectsQuestion(__('ui.consola.limpiar_base.confirmar', ['base' => $baseDatos]), $baseDatos)
        ->expectsOutputToContain("Se borraron {$totales[1]} fila(s) en {$totales[2]} tabla(s)")
        ->assertExitCode(0)
        ->run();

    expect(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0)
        ->and(DB::table('sec_usuario_preferencias')->pluck('tema', 'usuario_id')->all())->toBe([$this->adminId => 'oscuro'])
        ->and($plan)->toMatch('/'.__('ui.consola.limpiar_base.fila_preferencias_app').'\s*\|\s*2\s*\|/u');
});

it('si el borrado se corta, no borra ninguna fila ni ningún archivo', function () {
    $baseDatos = lbBaseDatos();

    // Una cuenta de panel con persona (no debería existir) impide borrar `sec_personas` a mitad del recorrido.
    DB::table('sec_usuarios')->where('id', $this->adminId)->update(['persona_id' => DB::table('sec_personas')->value('id')]);

    $contar = fn (): array => array_map(
        fn (string $tabla): int => DB::table($tabla)->count(),
        ['sec_usuarios', 'sec_personas', 'sec_usuario_roles', 'sol_terrenos', 'neg_ofertas', 'neg_mensajes', 'ver_documentos', 'flo_dron_fotos'],
    );
    $antes = $contar();
    $archivosAntes = Storage::disk('local')->allFiles();

    expect($archivosAntes)->not->toBe([])
        ->and(fn () => $this->artisan('agroya:limpiar-base')
            ->expectsQuestion(__('ui.consola.limpiar_base.confirmar', ['base' => $baseDatos]), $baseDatos)
            ->run())->toThrow(QueryException::class);

    expect($contar())->toBe($antes)
        ->and(Storage::disk('local')->allFiles())->toBe($archivosAntes);
});
