<?php

use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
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
 * `php artisan agroya:cuentas-demo`: las cuentas de revisión de las tiendas, creadas con los casos de uso del
 * alta del panel y la aprobación, contra el esquema completo (SQLite en memoria) y el catálogo real.
 */

uses(RefreshDatabase::class);

const CD_TELEFONO_CLIENTE = '70011122';

const CD_TELEFONO_OPERADOR = '70033344';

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

/** @return array<string, mixed> */
function cdOpciones(array $extra = []): array
{
    return [
        '--telefono-cliente' => CD_TELEFONO_CLIENTE,
        '--telefono-operador' => CD_TELEFONO_OPERADOR,
        '--correo-cliente' => 'cliente.demo@agrocom.example',
        '--correo-operador' => 'operador.demo@agrocom.example',
        '--no-interaction' => true,
        ...$extra,
    ];
}

/** Corre el comando y devuelve el código de salida y lo que imprimió. */
function cdCorrer(array $opciones): array
{
    $codigo = Artisan::call('agroya:cuentas-demo', $opciones);

    return [$codigo, Artisan::output()];
}

/** La contraseña de la cuenta, tal como la imprime la tabla final. */
function cdClaveImpresa(string $salida, string $usuario): string
{
    expect(preg_match('/'.preg_quote($usuario, '/').'\s*\|\s*\+\d+\s*\|\s*([A-Za-z0-9]+)/', $salida, $m))->toBe(1);

    return $m[1];
}

it('crea el cliente y el proveedor aprobados y verificados por la oficina, con dron, equipo y una solicitud abierta', function () {
    [$codigo, $salida] = cdCorrer(cdOpciones());

    expect($codigo)->toBe(0);

    $cliente = SecUser::query()->where('username', 'demo.cliente.59170011122')->firstOrFail();
    $operador = SecUser::query()->where('username', 'demo.operador.59170033344')->firstOrFail();
    expect($cliente->tipo_cuenta)->toBe(TipoCuenta::Cliente)
        ->and($cliente->telefono)->toBe('+59170011122')
        ->and($cliente->email)->toBe('cliente.demo@agrocom.example')
        ->and($operador->tipo_cuenta)->toBe(TipoCuenta::Proveedor);

    // Entran directo: sin la aceptación única de los documentos legales pendiente (ADR 0108).
    expect(app(AceptacionesLegales::class)->pendientesDe($cliente->id))->toBeNull()
        ->and(app(AceptacionesLegales::class)->pendientesDe($operador->id))->toBeNull();

    // Cliente: aprobado por el administrador, con el motivo de la cuenta demo en su historial.
    $fichaCliente = DB::table('sol_clientes')->where('usuario_id', $cliente->id)->first();
    expect($fichaCliente->estado)->toBe('aprobado')
        ->and((int) $fichaCliente->aprobado_por)->toBe($this->adminId)
        ->and((int) $fichaCliente->created_by)->toBe($this->adminId);
    expect(DB::table('sol_cliente_cambios_estado')->where('cliente_id', $fichaCliente->id)->where('estado_nuevo', 'aprobado')->value('motivo'))
        ->toContain('verificada por la oficina');

    // Proveedor independiente y su operador: aprobados, con la verificación (marcador) cargada y aprobada por la oficina.
    $proveedor = DB::table('prv_proveedores')->where('usuario_titular_id', $operador->id)->first();
    $fichaOperador = DB::table('prv_operadores')->where('proveedor_id', $proveedor->id)->first();
    expect($proveedor->estado)->toBe('aprobado')
        ->and($proveedor->tipo)->toBe('independiente')
        ->and($proveedor->disponibilidad)->toBe('disponible')
        ->and((int) $proveedor->created_by)->toBe($this->adminId)
        ->and($fichaOperador->estado)->toBe('aprobado');

    // Solo existen como `operador`: ya no hay documento con sujeto `proveedor` (ADR 0101, enmienda 2026-12-22).
    expect(DB::table('ver_documentos')->where('sujeto_tipo', 'proveedor')->count())->toBe(0);
    $documentos = DB::table('ver_documentos')->where('sujeto_tipo', 'operador')->get();
    expect($documentos)->toHaveCount(3)
        ->and($documentos->pluck('estado')->unique()->all())->toBe(['aprobado'])
        ->and($documentos->pluck('subido_por')->unique()->map(fn ($id) => (int) $id)->all())->toBe([$this->adminId]);
    expect(DB::table('prv_cambios_estado')->where('estado_nuevo', 'aprobado')->pluck('motivo')->all())
        ->each->toContain('verificada por la oficina');

    // Dron aprobado con sus dos fotos y un equipo vigente: el operador puede ofertar.
    $dron = DB::table('flo_drones')->where('dueno_proveedor_id', $proveedor->id)->first();
    expect($dron->estado)->toBe('aprobado')
        ->and(DB::table('flo_dron_fotos')->where('dron_id', $dron->id)->where('estado', 'aprobada')->count())->toBe(2)
        ->and(DB::table('flo_equipos')->where('dron_id', $dron->id)->where('operador_id', $fichaOperador->id)->exists())->toBeTrue();

    // Solicitud abierta en Santa Cruz, con montos exactos en decimal.
    $solicitud = DB::table('sol_solicitudes_servicio')->where('cliente_id', $fichaCliente->id)->first();
    expect($solicitud->estado)->toBe('abierta')
        ->and($solicitud->departamento_codigo)->toBe('07')
        ->and($solicitud->provincia_codigo)->toBe('0702')
        ->and((string) $solicitud->hectareas_solicitadas)->toStartWith('80')
        ->and((string) $solicitud->precio_ha_propuesto)->toStartWith('85')
        ->and((string) $solicitud->monto_estimado)->toStartWith('6800')
        ->and((int) $solicitud->created_by)->toBe($this->adminId);

    // Las contraseñas impresas son las de las cuentas.
    expect(Hash::check(cdClaveImpresa($salida, 'demo.cliente.59170011122'), $cliente->password))->toBeTrue()
        ->and(Hash::check(cdClaveImpresa($salida, 'demo.operador.59170033344'), $operador->password))->toBeTrue();
});

it('no guarda la contraseña en la bitácora', function () {
    [, $salida] = cdCorrer(cdOpciones());

    $claves = [cdClaveImpresa($salida, 'demo.cliente.59170011122'), cdClaveImpresa($salida, 'demo.operador.59170033344')];
    $bitacora = DB::table('plt_bitacoras')->get()->map(fn ($fila) => ($fila->antes ?? '').($fila->despues ?? ''))->implode("\n");

    expect($bitacora)->not->toBeEmpty()
        ->and($bitacora)->not->toContain('password');

    foreach ($claves as $clave) {
        expect($bitacora)->not->toContain($clave);
    }
});

it('una segunda corrida no duplica cuentas ni solicitudes y no muestra contraseñas', function () {
    cdCorrer(cdOpciones());
    $antes = [
        DB::table('sec_usuarios')->count(),
        DB::table('sol_solicitudes_servicio')->count(),
        DB::table('flo_drones')->count(),
        SecUser::query()->where('username', 'demo.cliente.59170011122')->value('password'),
    ];

    // Sin correos: las cuentas ya existen y no hacen falta.
    [$codigo, $salida] = cdCorrer(['--telefono-cliente' => CD_TELEFONO_CLIENTE, '--telefono-operador' => CD_TELEFONO_OPERADOR, '--no-interaction' => true]);

    expect($codigo)->toBe(0)
        ->and([
            DB::table('sec_usuarios')->count(),
            DB::table('sol_solicitudes_servicio')->count(),
            DB::table('flo_drones')->count(),
            SecUser::query()->where('username', 'demo.cliente.59170011122')->value('password'),
        ])->toBe($antes)
        ->and($salida)->toContain('--restablecer-clave');
});

it('con --restablecer-clave cambia las contraseñas de las cuentas que ya existen', function () {
    [, $primera] = cdCorrer(cdOpciones());
    $vieja = cdClaveImpresa($primera, 'demo.cliente.59170011122');

    [$codigo, $salida] = cdCorrer(cdOpciones(['--restablecer-clave' => true]));
    $nueva = cdClaveImpresa($salida, 'demo.cliente.59170011122');
    $hash = (string) SecUser::query()->where('username', 'demo.cliente.59170011122')->value('password');

    expect($codigo)->toBe(0)
        ->and($nueva)->not->toBe($vieja)
        ->and(Hash::check($nueva, $hash))->toBeTrue()
        ->and(Hash::check($vieja, $hash))->toBeFalse()
        ->and(Hash::check(cdClaveImpresa($salida, 'demo.operador.59170033344'), (string) SecUser::query()->where('username', 'demo.operador.59170033344')->value('password')))->toBeTrue()
        ->and(DB::table('sol_solicitudes_servicio')->count())->toBe(1);
});

it('sin interacción y sin teléfonos falla sin crear nada', function () {
    [$codigo, $salida] = cdCorrer(['--no-interaction' => true]);

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('--telefono-cliente')
        ->and($salida)->toContain('--telefono-operador')
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0);
});

it('rechaza un teléfono o un correo inválido como el alta real', function () {
    [$telefono] = cdCorrer(cdOpciones(['--telefono-cliente' => 'abc']));
    [$correo] = cdCorrer(cdOpciones(['--correo-operador' => 'no-es-correo']));

    expect($telefono)->toBe(1)
        ->and($correo)->toBe(1)
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0);
});

it('falla explicando que falta el administrador si no hay ninguno', function () {
    SecUserRole::query()->delete();

    [$codigo, $salida] = cdCorrer(cdOpciones());

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('administrador')
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0);
});

it('no toca una cuenta real que ya usa el teléfono', function () {
    SecUser::query()->create([
        'name' => 'Cliente Real', 'username' => 'cliente.real', 'password' => 'Clave1234', 'type' => TipoUsuario::Interno,
        'tipo_cuenta' => TipoCuenta::Cliente, 'telefono' => '+59170011122',
    ]);

    [$codigo] = cdCorrer(cdOpciones(['--restablecer-clave' => true]));

    expect($codigo)->toBe(1)
        ->and(Hash::check('Clave1234', (string) SecUser::query()->where('username', 'cliente.real')->value('password')))->toBeTrue();
});

it('si algo falla no deja cuentas ni archivos', function () {
    // El precio de la solicitud supera el máximo: falla en el último paso, con las cuentas y los archivos ya creados.
    config(['negociacion.precio_ha_maximo' => '10']);

    [$codigo] = cdCorrer(cdOpciones());

    expect($codigo)->toBe(1)
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', '!=', 'panel')->count())->toBe(0)
        ->and(DB::table('ver_documentos')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('corre en producción', function () {
    app()->detectEnvironment(fn () => 'production');

    [$codigo] = cdCorrer(cdOpciones());

    expect(app()->environment())->toBe('production')
        ->and($codigo)->toBe(0)
        ->and(DB::table('sol_solicitudes_servicio')->where('estado', 'abierta')->count())->toBe(1);
});
