<?php

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Flota\Aplicacion\GarantizaEquipoDeIndependiente;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Aplicacion\ResolverAprobacionDron;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El proveedor independiente es su propio operador (ADR 0028): su equipo (él
 * mismo + su dron) lo arma el sistema al registrar el dron y al aprobarlo, sin
 * que nadie tenga que armarlo a mano — ADR 0101. La misma regla vale para
 * cualquier `tipo` con una única cuenta operador vigente — un `tercero` o un
 * `propio` (Agrocom) incluidos: es la cuenta operador lo que manda, no el
 * tipo (enmienda del 2026-12-21). Con más de un operador tampoco se deja de
 * automatizar: el dron se empareja con quien lo registró
 * (`flo_drones.created_by`), si esa cuenta es uno de los operadores vivos —
 * un operador puede tener más de un dron. Sin esa huella, no se toca.
 */

uses(TestCase::class);

const GEI_TITULAR_INDEPENDIENTE = 801;
const GEI_TITULAR_TERCERO = 802;
const GEI_OPERADOR_TERCERO = 803;

function geiMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_auxiliares_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_flo_dron_fotos_table',
        'create_flo_dron_cambios_estado_table',
    ]);

    $ahora = now();

    DB::table('prv_proveedores')->insert([
        ['id' => 1, 'usuario_titular_id' => GEI_TITULAR_INDEPENDIENTE, 'tipo' => 'independiente', 'razon_social' => 'Alberto Operador', 'documento_fiscal' => '1111', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 2, 'usuario_titular_id' => GEI_TITULAR_TERCERO, 'tipo' => 'tercero', 'razon_social' => 'Drones del Oriente', 'documento_fiscal' => '2222', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);

    DB::table('prv_operadores')->insert([
        'id' => 11, 'proveedor_id' => 1, 'usuario_id' => GEI_TITULAR_INDEPENDIENTE, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    // La empresa (tercero) tiene su propia cuenta operador (un empleado suyo, no el titular): una sola,
    // así que es igual de inequívoca que la del independiente para el equipo automático.
    DB::table('prv_operadores')->insert([
        'id' => 12, 'proveedor_id' => 2, 'usuario_id' => GEI_OPERADOR_TERCERO, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

/** @return array{marca: string, modelo: string, capacidad_tanque_l: string} */
function geiDatosDeDron(string $modelo = 'T40'): array
{
    return ['marca' => 'DJI', 'modelo' => $modelo, 'capacidad_tanque_l' => '40.00'];
}

function geiFotoAprobada(int $dronId): void
{
    DB::table('flo_dron_fotos')->insert(['dron_id' => $dronId, 'archivo' => 'drones/'.$dronId.'/foto.jpg', 'estado' => 'aprobada', 'created_at' => now(), 'updated_at' => now()]);
}

beforeEach(fn () => geiMundo());

test('el independiente con un dron nuevo recibe su equipo automático al registrarlo', function () {
    $dron = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron());

    $equipo = DB::table('flo_equipos')->where('dron_id', $dron->id)->first();

    expect($equipo)->not->toBeNull()
        ->and((int) $equipo->proveedor_id)->toBe(1)
        ->and((int) $equipo->operador_id)->toBe(11)
        ->and($equipo->vigente_hasta)->toBeNull();
});

test('aprobar el dron no duplica el equipo que ya se armó al registrarlo', function () {
    $dron = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron());
    geiFotoAprobada($dron->id);

    app(ResolverAprobacionDron::class)->ejecutar($dron->id, AccionAprobacion::Aprobar, 999);

    expect(DB::table('flo_equipos')->where('dron_id', $dron->id)->count())->toBe(1)
        ->and(DB::table('flo_drones')->where('id', $dron->id)->value('estado'))->toBe('aprobado');
});

test('un dron que venía sin equipo (de antes de este ADR) lo recibe recién al aprobarlo', function () {
    $dronId = DB::table('flo_drones')->insertGetId([
        'dueno_proveedor_id' => 1, 'operador_proveedor_id' => 1, 'marca' => 'DJI', 'modelo' => 'T40',
        'capacidad_tanque_l' => '40.00', 'estado' => 'pendiente', 'origen' => 'externo', 'created_at' => now(), 'updated_at' => now(),
    ]);
    geiFotoAprobada($dronId);

    expect(DB::table('flo_equipos')->where('dron_id', $dronId)->count())->toBe(0);

    app(ResolverAprobacionDron::class)->ejecutar($dronId, AccionAprobacion::Aprobar, 999);

    $equipo = DB::table('flo_equipos')->where('dron_id', $dronId)->first();

    expect($equipo)->not->toBeNull()
        ->and((int) $equipo->operador_id)->toBe(11);
});

test('un proveedor tercero con una única cuenta operador también recibe el equipo automático al registrar un dron', function () {
    $dron = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_TERCERO, geiDatosDeDron('P100'));

    $equipo = DB::table('flo_equipos')->where('dron_id', $dron->id)->first();

    expect($equipo)->not->toBeNull()
        ->and((int) $equipo->proveedor_id)->toBe(2)
        ->and((int) $equipo->operador_id)->toBe(12)
        ->and($equipo->vigente_hasta)->toBeNull();
});

test('un proveedor tercero con más de un operador no recibe equipo automático si nadie de ellos registró el dron', function () {
    DB::table('prv_operadores')->insert([
        'id' => 13, 'proveedor_id' => 2, 'usuario_id' => GEI_OPERADOR_TERCERO + 1, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // El titular (802) registra el dron, pero no es ninguno de los dos operadores (803, 804): sin esa huella
    // inequívoca, no se arma el equipo — igual que antes, pero ahora por falta de dato, no por ser varios.
    $dron = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_TERCERO, geiDatosDeDron('P100'));

    expect(DB::table('flo_equipos')->where('dron_id', $dron->id)->count())->toBe(0);
});

test('un proveedor tercero con más de un operador SÍ recibe el equipo si quien registró el dron es uno de ellos (enmienda del 2026-12-21)', function () {
    DB::table('prv_operadores')->insert([
        'id' => 13, 'proveedor_id' => 2, 'usuario_id' => GEI_OPERADOR_TERCERO + 1, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    // `created_by` lo completa la autoría de fila (ADR 0007) desde el usuario autenticado; acá se fija a mano,
    // como quedaría con el operador 803 (uno de los dos) autenticado al registrar su dron.
    $dronId = DB::table('flo_drones')->insertGetId([
        'dueno_proveedor_id' => 2, 'operador_proveedor_id' => 2, 'marca' => 'DJI', 'modelo' => 'P100',
        'capacidad_tanque_l' => '40.00', 'estado' => 'pendiente', 'origen' => 'externo', 'created_by' => GEI_OPERADOR_TERCERO,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    app(GarantizaEquipoDeIndependiente::class)
        ->ejecutar(app(LecturaProveedores::class)->proveedor(2), $dronId, GEI_OPERADOR_TERCERO);

    $equipo = DB::table('flo_equipos')->where('dron_id', $dronId)->first();

    expect($equipo)->not->toBeNull()
        ->and((int) $equipo->operador_id)->toBe(12);
});

test('un segundo dron del independiente no desplaza el equipo del primero, y el registro igual se completa', function () {
    $dronA = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron('T40'));
    $dronB = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron('T50'));

    expect(DB::table('flo_equipos')->count())->toBe(1)
        ->and(DB::table('flo_equipos')->where('dron_id', $dronA->id)->whereNull('vigente_hasta')->exists())->toBeTrue()
        ->and(DB::table('flo_equipos')->where('dron_id', $dronB->id)->exists())->toBeFalse()
        // El segundo dron se registró igual, sin que la falta de equipo lo frene.
        ->and(DB::table('flo_drones')->where('id', $dronB->id)->exists())->toBeTrue();
});

test('aprobar el segundo dron no pisa el equipo del primero si el primero ya está aprobado', function () {
    $dronA = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron('T40'));
    app(ResolverAprobacionDron::class)->ejecutar($dronA->id, AccionAprobacion::Aprobar, 999);
    $dronB = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron('T50'));

    app(ResolverAprobacionDron::class)->ejecutar($dronB->id, AccionAprobacion::Aprobar, 999);

    expect(DB::table('flo_drones')->where('id', $dronB->id)->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_equipos')->where('dron_id', $dronB->id)->exists())->toBeFalse()
        ->and(DB::table('flo_equipos')->where('dron_id', $dronA->id)->whereNull('vigente_hasta')->whereNull('deleted_at')->exists())->toBeTrue();
});

test('si el equipo tiene un dron sin aprobar y se aprueba otro, el equipo pasa al aprobado (ADR 0103)', function () {
    $dronA = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron('T40'));
    $dronB = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron('T50'));

    app(ResolverAprobacionDron::class)->ejecutar($dronB->id, AccionAprobacion::Aprobar, 999);

    $vigentes = DB::table('flo_equipos')->whereNull('vigente_hasta')->whereNull('deleted_at')->pluck('dron_id')->all();
    expect($vigentes)->toBe([$dronB->id])
        ->and(DB::table('flo_drones')->where('id', $dronA->id)->value('estado'))->toBe('pendiente');
});

test('quien registró el dron lo aprueba sin fotos y el historial lo dice (ADR 0103)', function () {
    $dron = app(RegistrarDron::class)->ejecutar(GEI_TITULAR_INDEPENDIENTE, geiDatosDeDron());
    DB::table('flo_drones')->where('id', $dron->id)->update(['created_by' => 999]);

    app(ResolverAprobacionDron::class)->ejecutar($dron->id, AccionAprobacion::Aprobar, 999, motivoInterno: 'Lo vi en la oficina');

    expect(DB::table('flo_drones')->where('id', $dron->id)->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_dron_cambios_estado')->where('dron_id', $dron->id)->latest('id')->value('motivo'))
        ->toContain(__('aprobacion.constancia.fotos'))
        ->toContain('Lo vi en la oficina')
        ->toContain(__('aprobacion.constancia.propio'));
});
