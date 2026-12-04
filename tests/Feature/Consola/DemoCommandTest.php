<?php

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUserRole;
use Database\Seeders\Catalogo\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/*
 * `php artisan agroya:demo`: dos clientes y dos operadores de prueba, con terrenos en Santa Cruz
 * y tres solicitudes en distinto punto del ciclo (abierta sin ofertas, abierta con ofertas,
 * adjudicada con chat) — todo por los casos de uso del dominio (Negociar, Mensajeria…).
 */

uses(RefreshDatabase::class);

const DEMO_CLAVE = 'ClaveDemo1234';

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
});

/** Corre el comando y devuelve el código de salida y lo que imprimió. */
function demoCorrer(array $opciones = []): array
{
    $codigo = Artisan::call('agroya:demo', ['--clave' => DEMO_CLAVE, '--no-interaction' => true, ...$opciones]);

    return [$codigo, Artisan::output()];
}

it('crea los cuatro cuentas aprobadas y el proveedor con dron, sin prefijo en el usuario', function () {
    [$codigo] = demoCorrer();

    expect($codigo)->toBe(0);

    foreach (['cliente1' => TipoCuenta::Cliente, 'cliente2' => TipoCuenta::Cliente, 'operador1' => TipoCuenta::Proveedor, 'operador2' => TipoCuenta::Proveedor] as $username => $tipo) {
        $cuenta = SecUser::query()->where('username', $username)->first();
        expect($cuenta)->not->toBeNull("falta la cuenta {$username}")
            ->and($cuenta->tipo_cuenta)->toBe($tipo)
            ->and(Hash::check(DEMO_CLAVE, $cuenta->password))->toBeTrue();

        $persona = SecPersona::query()->find($cuenta->persona_id);
        expect($persona)->not->toBeNull()
            ->and($persona->documento_numero)->toStartWith('DEMO');
    }

    $fichaOperador1 = DB::table('prv_proveedores')->where('usuario_titular_id', SecUser::query()->where('username', 'operador1')->value('id'))->first();
    expect($fichaOperador1->estado)->toBe('aprobado')
        ->and(DB::table('flo_drones')->where('dueno_proveedor_id', $fichaOperador1->id)->where('numero_serie', 'DEMO-DRN-001')->where('estado', 'aprobado')->exists())->toBeTrue();
});

it('deja una solicitud abierta sin ofertas, otra con ofertas de los dos operadores y otra adjudicada con chat', function () {
    demoCorrer();

    $cliente1 = DB::table('sol_clientes')->where('usuario_id', SecUser::query()->where('username', 'cliente1')->value('id'))->first();
    $cliente2 = DB::table('sol_clientes')->where('usuario_id', SecUser::query()->where('username', 'cliente2')->value('id'))->first();

    $solicitudes = DB::table('sol_solicitudes_servicio')->whereIn('cliente_id', [$cliente1->id, $cliente2->id])->get()->keyBy('estado');

    expect($solicitudes)->toHaveCount(3)
        ->and($solicitudes->has('abierta'))->toBeTrue()
        ->and($solicitudes->has('con_ofertas'))->toBeTrue()
        ->and($solicitudes->has('adjudicada'))->toBeTrue();

    $sinOfertas = $solicitudes->get('abierta');
    expect(DB::table('neg_ofertas')->where('solicitud_id', $sinOfertas->id)->count())->toBe(0);

    $conOfertas = $solicitudes->get('con_ofertas');
    $ofertas = DB::table('neg_ofertas')->where('solicitud_id', $conOfertas->id)->get();
    expect($ofertas)->toHaveCount(2)
        ->and($ofertas->pluck('estado')->unique()->all())->toBe(['vigente'])
        ->and($ofertas->pluck('proveedor_id')->unique())->toHaveCount(2);

    $adjudicada = $solicitudes->get('adjudicada');
    expect($adjudicada->proveedor_id)->not->toBeNull()
        ->and($adjudicada->equipo_id)->not->toBeNull()
        ->and((string) $adjudicada->precio_ha_acordado)->toStartWith('95');

    // El último mensaje es el evento de sistema que la negociación escribe sola al adjudicar
    // (`RegistrarEventoEnElChat`, diferido hasta que confirma la transacción más externa); los
    // otros tres son los del chat de prueba, insertados antes dentro de esa misma transacción.
    $mensajes = DB::table('neg_mensajes')->where('solicitud_id', $adjudicada->id)->orderBy('id')->get();
    expect($mensajes)->toHaveCount(4)
        ->and($mensajes->pluck('autor_rol')->all())->toBe(['cliente', 'proveedor', 'cliente', 'sistema']);
});

it('no guarda la contraseña en la bitácora', function () {
    demoCorrer();

    $bitacora = DB::table('plt_bitacoras')->get()->map(fn ($fila) => ($fila->antes ?? '').($fila->despues ?? ''))->implode("\n");

    expect($bitacora)->not->toBeEmpty()
        ->and($bitacora)->not->toContain('password')
        ->and($bitacora)->not->toContain(DEMO_CLAVE);
});

it('una segunda corrida no duplica nada', function () {
    demoCorrer();

    $antes = [
        DB::table('sec_usuarios')->count(),
        DB::table('sol_terrenos')->count(),
        DB::table('sol_solicitudes_servicio')->count(),
        DB::table('neg_ofertas')->count(),
        DB::table('neg_mensajes')->count(),
        DB::table('flo_drones')->count(),
    ];

    [$codigo] = demoCorrer();

    expect($codigo)->toBe(0)
        ->and([
            DB::table('sec_usuarios')->count(),
            DB::table('sol_terrenos')->count(),
            DB::table('sol_solicitudes_servicio')->count(),
            DB::table('neg_ofertas')->count(),
            DB::table('neg_mensajes')->count(),
            DB::table('flo_drones')->count(),
        ])->toBe($antes);
});

it('con --restablecer-clave cambia la contraseña de las cuentas que ya existen', function () {
    demoCorrer();

    $hashAntes = SecUser::query()->where('username', 'cliente1')->value('password');

    [$codigo] = demoCorrer(['--restablecer-clave' => true]);
    $hashDespues = SecUser::query()->where('username', 'cliente1')->value('password');

    expect($codigo)->toBe(0)
        ->and(Hash::check(DEMO_CLAVE, $hashDespues))->toBeTrue()
        // Misma clave, pero el hash cambia porque se volvió a guardar (y los tokens del dispositivo se revocaron).
        ->and($hashDespues)->not->toBe($hashAntes);
});

it('rechaza una contraseña demasiado corta y no crea nada', function () {
    $codigo = Artisan::call('agroya:demo', ['--clave' => 'corta', '--no-interaction' => true]);

    expect($codigo)->toBe(1)
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0);
});

it('falla sin tocar nada si no hay administrador', function () {
    SecUserRole::query()->delete();

    [$codigo, $salida] = demoCorrer();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('administrador')
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0);
});

it('no toca una cuenta real que ya usa uno de los cuatro nombres de usuario', function () {
    SecUser::query()->create([
        'name' => 'Cliente Real', 'username' => 'cliente1', 'password' => 'Clave1234', 'type' => TipoUsuario::Interno,
        'tipo_cuenta' => TipoCuenta::Cliente, 'telefono' => '+59170099999',
    ]);

    [$codigo] = demoCorrer();

    expect($codigo)->toBe(1)
        ->and(Hash::check('Clave1234', (string) SecUser::query()->where('username', 'cliente1')->value('password')))->toBeTrue()
        ->and(DB::table('sec_usuarios')->where('username', 'cliente2')->exists())->toBeFalse();
});

it('si algo falla no deja cuentas ni archivos', function () {
    // El precio de una de las solicitudes supera el máximo: falla a mitad de camino.
    config(['negociacion.precio_ha_maximo' => '10']);

    [$codigo] = demoCorrer();

    expect($codigo)->toBe(1)
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0)
        ->and(DB::table('prv_documentos')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});
