<?php

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUserRole;
use Database\Seeders\Catalogo\CatalogoSeeder;
use Database\Seeders\Demo\CuentasDemo;
use Database\Seeders\Demo\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Las cuentas de cliente y proveedor que siembra la demo nacen sin usuario ni contraseña y con el teléfono verificado
 * (ADR 0082); el administrador del panel conserva los suyos. Las únicas con usuario son las que un script usa para
 * entrar hasta que exista el ingreso por celular (`CuentasDemo::CON_USUARIO`).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('es');
    app()->detectEnvironment(fn () => 'local');
    Storage::fake('local');
    config(['medios.disco' => 'local', 'proveedores.disco_documentos' => 'local']);

    $this->seed(CatalogoSeeder::class);

    $admin = SecUser::query()->create([
        'name' => 'Admin Plataforma', 'username' => 'miguelo', 'email' => null, 'password' => '0000',
        'type' => TipoUsuario::Interno, 'tipo_cuenta' => TipoCuenta::Panel, 'persona_id' => null,
    ]);
    (new SecUserRole(['usuario_id' => $admin->id, 'rol_id' => SecRole::query()->where('name', 'administrador')->value('id')]))->save();
});

it('siembra clientes y proveedores sin usuario ni contraseña, con teléfono verificado, y no duplica al repetir', function () {
    $this->seed(DemoSeeder::class);
    $cuentas = SecUser::query()->whereIn('tipo_cuenta', ['cliente', 'proveedor'])->get();
    $total = $cuentas->count();

    expect($total)->toBeGreaterThanOrEqual(count(CuentasDemo::CUENTAS));

    foreach ($cuentas as $cuenta) {
        expect($cuenta->telefono)->not->toBeNull()
            ->and($cuenta->telefono_verificado_en)->not->toBeNull();

        $conUsuario = in_array($cuenta->username, CuentasDemo::CON_USUARIO, true);
        expect($cuenta->username === null || $conUsuario)->toBeTrue("{$cuenta->username} no debería tener usuario");

        if (! $conUsuario) {
            expect($cuenta->getRawOriginal('password'))->toBeNull();
        }
    }

    foreach (array_keys(CuentasDemo::CUENTAS) as $clave) {
        expect(CuentasDemo::id($clave))->not->toBeNull("falta la cuenta {$clave}");
    }

    $admin = SecUser::query()->where('username', 'miguelo')->firstOrFail();
    expect($admin->getRawOriginal('password'))->not->toBeNull();

    $this->seed(DemoSeeder::class);
    expect(SecUser::query()->whereIn('tipo_cuenta', ['cliente', 'proveedor'])->count())->toBe($total)
        ->and(DB::table('sec_usuarios')->whereIn('tipo_cuenta', ['cliente', 'proveedor'])->whereNotNull('username')->count())->toBe(count(CuentasDemo::CON_USUARIO));
});
