<?php

use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `agroya:equipos-de-independientes` repara los datos de antes del ADR 0101:
 * un proveedor con una única cuenta operador vigente — el independiente,
 * pero también un `tercero` o `propio` con un solo operador (enmienda del
 * 2026-12-21: es la cuenta operador lo que manda, no `tipo`) — con un dron
 * `pendiente` o `aprobado` que se quedó sin su equipo automático.
 */

uses(TestCase::class);

const EDI_TITULAR = 821;
const EDI_TITULAR_TERCERO = 822;

function ediMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_auxiliares_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
    ]);

    $ahora = now();
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => EDI_TITULAR, 'tipo' => 'independiente', 'razon_social' => 'Alberto Operador', 'documento_fiscal' => '1111', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert(['id' => 11, 'proveedor_id' => 1, 'usuario_id' => EDI_TITULAR, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
}

function ediDron(int $id, string $estado = 'aprobado', int $proveedorId = 1): void
{
    DB::table('flo_drones')->insert([
        'id' => $id, 'dueno_proveedor_id' => $proveedorId, 'operador_proveedor_id' => $proveedorId, 'marca' => 'DJI', 'modelo' => 'T40',
        'capacidad_tanque_l' => '40.00', 'estado' => $estado, 'origen' => 'externo', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(fn () => ediMundo());

test('--simular informa lo que armaría, sin escribir nada', function () {
    ediDron(1, 'aprobado');

    $this->artisan('agroya:equipos-de-independientes', ['--simular' => true])->assertSuccessful();

    expect(DB::table('flo_equipos')->count())->toBe(0);
});

test('repara el equipo que falta de un independiente con un dron aprobado', function () {
    ediDron(1, 'aprobado');

    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();

    $equipo = DB::table('flo_equipos')->where('dron_id', 1)->first();

    expect($equipo)->not->toBeNull()
        ->and((int) $equipo->operador_id)->toBe(11)
        ->and($equipo->vigente_hasta)->toBeNull();
});

test('también repara un dron todavía pendiente', function () {
    ediDron(1, 'pendiente');

    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();

    expect(DB::table('flo_equipos')->where('dron_id', 1)->exists())->toBeTrue();
});

test('un dron dado de baja o rechazado no recibe equipo', function () {
    ediDron(1, 'baja');
    ediDron(2, 'rechazado');

    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();

    expect(DB::table('flo_equipos')->count())->toBe(0);
});

test('correrlo de nuevo no duplica lo ya reparado', function () {
    ediDron(1);

    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();
    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();

    expect(DB::table('flo_equipos')->where('dron_id', 1)->count())->toBe(1);
});

test('un dron de un proveedor tercero con una única cuenta operador también se repara', function () {
    DB::table('prv_proveedores')->insert(['id' => 2, 'usuario_titular_id' => EDI_TITULAR_TERCERO, 'tipo' => 'tercero', 'razon_social' => 'Drones SRL', 'documento_fiscal' => '3333', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('prv_operadores')->insert(['id' => 12, 'proveedor_id' => 2, 'usuario_id' => EDI_TITULAR_TERCERO + 1, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    ediDron(5, 'aprobado', 2);

    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();

    $equipo = DB::table('flo_equipos')->where('dron_id', 5)->first();

    expect($equipo)->not->toBeNull()
        ->and((int) $equipo->operador_id)->toBe(12);
});

test('un dron de un proveedor tercero con más de un operador no se toca si no hay huella de quién lo registró', function () {
    DB::table('prv_proveedores')->insert(['id' => 2, 'usuario_titular_id' => EDI_TITULAR_TERCERO, 'tipo' => 'tercero', 'razon_social' => 'Drones SRL', 'documento_fiscal' => '3333', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('prv_operadores')->insert(['id' => 12, 'proveedor_id' => 2, 'usuario_id' => EDI_TITULAR_TERCERO + 1, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('prv_operadores')->insert(['id' => 13, 'proveedor_id' => 2, 'usuario_id' => EDI_TITULAR_TERCERO + 2, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    ediDron(5, 'aprobado', 2); // sin `created_by`: datos de antes de esa columna, o un alta vieja.

    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();

    expect(DB::table('flo_equipos')->count())->toBe(0);
});

test('un dron de un proveedor tercero con más de un operador se repara si lo registró uno de ellos (enmienda del 2026-12-21)', function () {
    DB::table('prv_proveedores')->insert(['id' => 2, 'usuario_titular_id' => EDI_TITULAR_TERCERO, 'tipo' => 'tercero', 'razon_social' => 'Drones SRL', 'documento_fiscal' => '3333', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('prv_operadores')->insert(['id' => 12, 'proveedor_id' => 2, 'usuario_id' => EDI_TITULAR_TERCERO + 1, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('prv_operadores')->insert(['id' => 13, 'proveedor_id' => 2, 'usuario_id' => EDI_TITULAR_TERCERO + 2, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('flo_drones')->insert([
        'id' => 5, 'dueno_proveedor_id' => 2, 'operador_proveedor_id' => 2, 'marca' => 'DJI', 'modelo' => 'T40',
        'capacidad_tanque_l' => '40.00', 'estado' => 'aprobado', 'origen' => 'externo', 'created_by' => EDI_TITULAR_TERCERO + 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('agroya:equipos-de-independientes')->assertSuccessful();

    $equipo = DB::table('flo_equipos')->where('dron_id', 5)->first();
    expect($equipo)->not->toBeNull()->and((int) $equipo->operador_id)->toBe(12);
});
