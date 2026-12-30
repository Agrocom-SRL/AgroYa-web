<?php

use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Infraestructura\Http\Controllers\Api\DronesController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\MiProveedorController;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El operador de un proveedor (por ejemplo, el operador propio de Agrocom) ve en solo lectura el
 * proveedor al que pertenece y los drones de sus equipos; no gestiona nada. Antes recibía 403
 * porque solo el titular tenía permiso. Un rol sin ninguno de los dos permisos sigue en 403 y
 * nadie ve el proveedor ni los drones de otro.
 */

uses(TestCase::class);

const PV_TITULAR = 301;
const PV_OPERADOR = 302;
const PV_OTRO_OPERADOR = 303;
const PV_CLIENTE = 304;

function pvMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_auxiliares_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_flo_dron_fotos_table',
        'create_sol_solicitudes_servicio_table',
    ]);

    foreach (['flo_dron_fotos', 'flo_equipos', 'flo_drones', 'ver_documentos', 'prv_operadores', 'prv_proveedores'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('prv_proveedores')->insert([
        ['id' => 1, 'usuario_titular_id' => PV_TITULAR, 'tipo' => 'propio', 'nombre' => 'Agrocom SRL', 'telefono' => '+591 33512000', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 2, 'usuario_titular_id' => 999, 'tipo' => 'tercero', 'nombre' => 'Otro Proveedor', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);
    DB::table('prv_operadores')->insert([
        ['id' => 11, 'proveedor_id' => 1, 'usuario_id' => PV_OPERADOR, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 12, 'proveedor_id' => 2, 'usuario_id' => PV_OTRO_OPERADOR, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);
    foreach ([[1, 1, 'Agras T40'], [2, 1, 'Agras T25'], [3, 2, 'Dron ajeno']] as [$id, $proveedor, $modelo]) {
        DB::table('flo_drones')->insert(['id' => $id, 'dueno_proveedor_id' => $proveedor, 'operador_proveedor_id' => $proveedor, 'marca' => 'DJI', 'modelo' => $modelo, 'capacidad_tanque_l' => '40.00', 'estado' => 'aprobado', 'origen' => 'flota_agrocom', 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
    // Los dos drones de Agrocom ya tienen su foto aprobada (ADR 0101: el operador también recorre los pasos de
    // dron en `siguiente_paso`; estas pruebas giran en torno a los documentos, no al dron).
    foreach ([1, 2] as $dronId) {
        DB::table('flo_dron_fotos')->insert(['dron_id' => $dronId, 'archivo' => 'foto.jpg', 'estado' => 'aprobada', 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
    // El operador 11 opera solo el dron 2; el dron 1 de Agrocom está en un equipo de otro operador.
    DB::table('flo_equipos')->insert([
        ['id' => 21, 'proveedor_id' => 1, 'operador_id' => 11, 'dron_id' => 2, 'vigente_desde' => '2026-01-01', 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 22, 'proveedor_id' => 2, 'operador_id' => 12, 'dron_id' => 3, 'vigente_desde' => '2026-01-01', 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);

    app()->instance(LecturaEquipos::class, new class implements LecturaEquipos
    {
        public function aptosDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }

        public function equiposDeCuenta(int $usuarioId, bool $soloVigentes = true, ?DateTimeImmutable $hoy = null): array
        {
            return match ($usuarioId) {
                PV_OPERADOR => [21],
                PV_OTRO_OPERADOR => [22],
                default => [],
            };
        }

        public function tieneEquipoApto(int $proveedorId, ?DateTimeImmutable $hoy = null): bool
        {
            return $proveedorId === 1;
        }

        public function vigentesDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }
    });
}

/** @param  list<string>  $permisos */
function pvComo(int $usuarioId, array $permisos): Request
{
    Auth::guard('sanctum')->setUser(new GenericUser(['id' => $usuarioId]));

    app()->instance(IdentidadOperarioToken::class, new class($permisos) implements IdentidadOperarioToken
    {
        /** @param  list<string>  $permisos */
        public function __construct(private readonly array $permisos) {}

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function tienePermiso(Request $request, string $codigo): bool
        {
            return in_array($codigo, $this->permisos, true);
        }
    });

    return Request::create('/api/proveedores/mi');
}

function pvMi(int $usuarioId, array $permisos): JsonResponse
{
    $peticion = pvComo($usuarioId, $permisos);

    return app(MiProveedorController::class)->show($peticion);
}

function pvDrones(int $usuarioId, array $permisos): JsonResponse
{
    $peticion = pvComo($usuarioId, $permisos);

    return app(DronesController::class)->index($peticion);
}

function pvEstatus(callable $accion): int
{
    try {
        $accion();
    } catch (HttpException $excepcion) {
        return $excepcion->getStatusCode();
    }

    return 200;
}

test('el operador propio de Agrocom ve su proveedor en solo lectura, sin el documento fiscal', function () {
    pvMundo();
    $respuesta = pvMi(PV_OPERADOR, ['proveedores.cuenta.ver']);
    $datos = json_decode((string) $respuesta->getContent(), true, 512, JSON_THROW_ON_ERROR);

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($datos['proveedor']['nombre'])->toBe('Agrocom SRL')
        ->and($datos['proveedor']['tipo'])->toBe('propio')
        ->and($datos['proveedor'])->not->toHaveKey('documento_fiscal')
        ->and($datos['apto_para_ofertas'])->toBeTrue()
        ->and($datos['documentos_faltantes'])->toBeArray()
        ->and(json_encode($datos))->not->toContain('1018273029');
});

test('el titular sigue viendo su proveedor completo con el permiso de gestión', function () {
    pvMundo();
    $datos = json_decode((string) pvMi(PV_TITULAR, ['proveedores.cuenta.gestionar'])->getContent(), true, 512, JSON_THROW_ON_ERROR);

    expect($datos['proveedor'])->not->toHaveKey('documento_fiscal');
});

test('una cuenta sin permiso de proveedor recibe 403 y un operador sin registro recibe 404', function () {
    pvMundo();

    expect(pvEstatus(fn () => pvMi(PV_CLIENTE, ['solicitudes.solicitud.gestionar'])))->toBe(403)
        ->and(pvEstatus(fn () => pvDrones(PV_CLIENTE, ['solicitudes.solicitud.gestionar'])))->toBe(403)
        ->and(pvEstatus(fn () => pvMi(PV_CLIENTE, ['proveedores.cuenta.ver'])))->toBe(404);
});

test('el operador ve solo los drones de sus equipos y nunca los de otro proveedor', function () {
    pvMundo();

    $propios = json_decode((string) pvDrones(PV_OPERADOR, ['proveedores.cuenta.ver'])->getContent(), true, 512, JSON_THROW_ON_ERROR)['data'];
    $delOtro = json_decode((string) pvDrones(PV_OTRO_OPERADOR, ['proveedores.cuenta.ver'])->getContent(), true, 512, JSON_THROW_ON_ERROR)['data'];
    $titular = json_decode((string) pvDrones(PV_TITULAR, ['proveedores.cuenta.gestionar'])->getContent(), true, 512, JSON_THROW_ON_ERROR)['data'];

    expect(array_column($propios, 'modelo'))->toBe(['Agras T25'])
        ->and(array_column($delOtro, 'modelo'))->toBe(['Dron ajeno'])
        ->and(array_column($titular, 'modelo'))->toBe(['Agras T40', 'Agras T25'])
        // El principal es el dron del equipo de cada cuenta (ADR 0105).
        ->and(array_column($propios, 'principal'))->toBe([true])
        ->and(array_column($titular, 'principal'))->toBe([false, true]);
});

test('el permiso de ver lo tiene el operador y no el cliente', function () {
    $de = fn (string $lista): array => config('permisos_app.'.$lista);

    expect($de('operador'))->toContain('proveedores.cuenta.ver')
        ->and($de('proveedor'))->not->toContain('proveedores.cuenta.ver')
        ->and($de('cliente'))->not->toContain('proveedores.cuenta.ver')
        ->and($de('operador'))->not->toContain('proveedores.cuenta.gestionar');
});

test('una foto enviada sale de lo que falta subir y el paso pasa a revisión cuando no queda nada', function () {
    pvMundo();
    DB::table('prv_operadores')->where('id', 11)->update(['estado' => 'pendiente']);
    $ahora = now();
    $subir = fn (string $tipo, string $estado) => DB::table('ver_documentos')->insert(['sujeto_tipo' => 'operador', 'sujeto_id' => 11, 'tipo' => $tipo, 'archivo_ref' => "documentos/{$tipo}.jpg", 'mime' => 'image/jpeg', 'bytes' => 900, 'estado' => $estado, 'subido_por' => PV_OPERADOR, 'created_at' => $ahora, 'updated_at' => $ahora]);
    $leer = fn (): array => json_decode((string) pvMi(PV_OPERADOR, ['proveedores.cuenta.ver'])->getContent(), true, 512, JSON_THROW_ON_ERROR);

    $subir('cedula_anverso', 'en_revision');
    $datos = $leer();

    expect($datos['documentos_faltantes'])->toBe(['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->and($datos['documentos_por_subir'])->toBe(['selfie', 'cedula_reverso'])
        ->and($datos['siguiente_paso'])->toBe('subir_documentos');

    $subir('selfie', 'en_revision');
    $subir('cedula_reverso', 'rechazado');

    expect($leer()['documentos_por_subir'])->toBe(['cedula_reverso']);

    $subir('cedula_reverso', 'en_revision');
    $datos = $leer();

    expect($datos['documentos_por_subir'])->toBe([])
        ->and($datos['siguiente_paso'])->toBe('en_revision');
});
test('el operador de un tercero del que no es titular ve su nombre y su teléfono, nunca los del titular', function () {
    pvMundo();
    DB::table('prv_proveedores')->where('id', 2)->update(['nombre' => 'Persona Titular', 'telefono' => '+59170000999']);
    DB::table('sec_usuarios')->insert(['id' => PV_OTRO_OPERADOR, 'name' => 'Persona Operadora', 'username' => 'po', 'password' => 'x', 'telefono' => '+59170000303', 'created_at' => now(), 'updated_at' => now()]);

    $respuesta = (string) pvMi(PV_OTRO_OPERADOR, ['proveedores.cuenta.ver'])->getContent();
    $datos = json_decode($respuesta, true, 512, JSON_THROW_ON_ERROR);

    expect($datos['proveedor']['nombre'])->toBe('Persona Operadora')
        ->and($datos['proveedor']['telefono'])->toBe('+59170000303')
        ->and($respuesta)->not->toContain('Persona Titular')->not->toContain('70000999');
});
