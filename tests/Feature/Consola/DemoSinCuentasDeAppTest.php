<?php

use App\Dominios\Compartido\Aplicacion\GuardarConfiguracion;
use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\AdminPlataformaSeeder;
use Database\Seeders\Catalogo\CatalogoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * La beta arranca sin cuentas de las apps (decisión del dueño, 2026-12-15): la demo siembra la plataforma y los drones
 * operativos de Agrocom, pero ningún cliente, proveedor u operador ni datos que cuelguen de ellos. Las personas se
 * registran con su celular desde cada app. El único usuario sembrado es el administrador del panel `admin` / `0000`.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->detectEnvironment(fn () => 'local');

    $this->seed(CatalogoSeeder::class);

    $this->seed(AdminPlataformaSeeder::class);
});

it('siembra la demo sin cuentas de las apps ni datos de ejemplo, con admin como único usuario, y es idempotente', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(SecUser::query()->whereIn('tipo_cuenta', [TipoCuenta::Cliente->value, TipoCuenta::Proveedor->value])->count())->toBe(0)
        ->and(DB::table('sol_solicitudes_servicio')->count())->toBe(0)
        ->and(DB::table('ope_drones')->count())->toBe(3);

    expect(SecUser::query()->pluck('username')->all())->toBe(['admin']);

    $admin = SecUser::query()->where('username', 'admin')->firstOrFail();
    expect(DB::table('sec_usuario_roles as ur')->join('sec_roles as r', 'r.id', '=', 'ur.rol_id')->where('ur.usuario_id', $admin->id)->whereNull('ur.deleted_at')->pluck('r.name')->all())->toBe(['administrador'])
        ->and(Hash::check('0000', (string) $admin->getRawOriginal('password')))->toBeTrue();
});

it('no siembra configuración del sistema ni pisa la que cargó el administrador', function () {
    $this->seed(DemoSeeder::class);
    expect(DB::table('plt_configuraciones')->count())->toBe(0);

    app(GuardarConfiguracion::class)->ejecutar('correo', ['correo.remitente' => 'cuenta@gmail.com']);
    $this->seed(DemoSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(app(LecturaConfiguracion::class)->valor('correo.remitente'))->toBe('cuenta@gmail.com');
});
