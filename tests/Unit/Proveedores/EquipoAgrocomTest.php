<?php

use App\Dominios\Proveedores\Aplicacion\MarcarEquipoAgrocom;
use App\Dominios\Proveedores\Aplicacion\SepararEquipoAgrocom;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Proveedores\Infraestructura\Http\Resources\ProveedorResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0119: el equipo Agrocom son cuentas `independiente` marcadas. Contra el ESQUEMA REAL (SQLite en memoria).
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_roles_table', 'create_sec_usuario_roles_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'create_flo_drones_table', 'create_flo_equipos_table',
        'create_sol_solicitudes_servicio_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
    ]);
});

function eqaCuenta(int $id, string $nombre): void
{
    DB::table('sec_usuarios')->insert(['id' => $id, 'name' => $nombre, 'username' => "u{$id}", 'password' => 'x', 'tipo_cuenta' => 'proveedor', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
}

function eqaProveedor(int $id, string $tipo, ?int $titular, bool $marcado = false): void
{
    DB::table('prv_proveedores')->insert(['id' => $id, 'tipo' => $tipo, 'usuario_titular_id' => $titular, 'nombre' => "P{$id}", 'estado' => 'aprobado', 'es_de_agrocom' => $marcado, 'created_at' => now(), 'updated_at' => now()]);
}

it('pone a los marcados en el grupo de Agrocom y en ningún otro', function () {
    eqaProveedor(1, 'propio', null);
    eqaProveedor(2, 'independiente', 20, marcado: true);
    eqaProveedor(3, 'independiente', 30);

    $lectura = app(LecturaProveedores::class);
    $ids = static fn (string $grupo): array => array_map(static fn ($p): int => $p->id, $lectura->aprobadosDelGrupo($grupo));

    expect($ids('propio'))->toBe([1, 2])
        ->and($ids('tercero'))->toBe([3])
        ->and($lectura->proveedor(2)->tienePrioridad())->toBeTrue()
        ->and($lectura->proveedor(3)->tienePrioridad())->toBeFalse();
});

it('marca y quita solo cuentas independientes, con bitácora', function () {
    eqaProveedor(1, 'propio', null);
    eqaProveedor(3, 'independiente', 30);
    $antes = DB::table('plt_bitacoras')->count();

    expect(app(MarcarEquipoAgrocom::class)->ejecutar(1, true))->toBeFalse()
        ->and(app(MarcarEquipoAgrocom::class)->ejecutar(3, true))->toBeTrue()
        ->and(Proveedor::query()->find(3)->es_de_agrocom)->toBeTrue()
        ->and(DB::table('plt_bitacoras')->count())->toBe($antes + 1);
});

it('no entrega la marca en la API', function () {
    eqaProveedor(2, 'independiente', 20, marcado: true);

    $salida = json_encode((new ProveedorResource(Proveedor::query()->findOrFail(2)))->resolve(request()));

    expect($salida)->not->toContain('agrocom')->and($salida)->toContain('"tipo":"independiente"');
});

it('separa a los operadores de la cuenta interna sin mover a quien tiene algo abierto', function () {
    Carbon::setTestNow('2027-03-01 10:00:00');
    eqaProveedor(1, 'propio', null);
    foreach (['proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'ambito' => 'app', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    foreach ([11 => 'Ana Libre', 12 => 'Beto Ocupado'] as $id => $nombre) {
        eqaCuenta($id, $nombre);
        DB::table('prv_operadores')->insert(['id' => $id + 100, 'proveedor_id' => 1, 'usuario_id' => $id, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('flo_drones')->insert(['id' => $id, 'dueno_proveedor_id' => 1, 'operador_proveedor_id' => 1, 'marca' => 'DJI', 'modelo' => "T{$id}", 'capacidad_tanque_l' => '40.00', 'estado' => 'aprobado', 'origen' => 'flota_agrocom', 'created_by' => $id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('flo_equipos')->insert(['id' => $id, 'proveedor_id' => 1, 'operador_id' => $id + 100, 'dron_id' => $id, 'vigente_desde' => '2027-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('neg_ofertas')->insert(['id' => 1, 'uuid_cliente' => 'u-1', 'solicitud_id' => 9, 'proveedor_id' => 1, 'equipo_id' => 12, 'numero' => 1, 'autor' => 'proveedor', 'tipo' => 'contraoferta', 'precio_ha' => '100.00', 'monto_estimado' => '1000.00', 'estado' => 'vigente', 'vence_en' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);

    $simulado = app(SepararEquipoAgrocom::class)->ejecutar(false);

    expect(array_column($simulado, 'motivo'))->toBe([null, 'oferta_abierta'])
        ->and(Proveedor::query()->count())->toBe(1);

    app(SepararEquipoAgrocom::class)->ejecutar(true);

    $nuevo = Proveedor::query()->where('usuario_titular_id', 11)->firstOrFail();

    expect($nuevo->tipo->value)->toBe('independiente')
        ->and($nuevo->es_de_agrocom)->toBeTrue()
        ->and($nuevo->estado->value)->toBe('aprobado')
        ->and((int) DB::table('prv_operadores')->where('id', 111)->value('proveedor_id'))->toBe($nuevo->id)
        ->and((int) DB::table('prv_operadores')->where('id', 112)->value('proveedor_id'))->toBe(1)
        ->and((int) DB::table('flo_drones')->where('id', 11)->value('dueno_proveedor_id'))->toBe($nuevo->id)
        ->and((int) DB::table('flo_drones')->where('id', 12)->value('dueno_proveedor_id'))->toBe(1)
        ->and((int) DB::table('flo_equipos')->where('operador_id', 111)->whereNull('vigente_hasta')->value('proveedor_id'))->toBe($nuevo->id)
        ->and(array_column(app(SepararEquipoAgrocom::class)->ejecutar(true), 'operador_id'))->toBe([112]);
});
