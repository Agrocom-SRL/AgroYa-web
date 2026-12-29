<?php

use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\MiProveedorController;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `siguiente_paso` de `GET /api/proveedores/mi` guía el registro cortado antes del dron: documentos, dron, fotos del dron y
 * revisión. Los pide cualquier cuenta que opere drones (ADR 0101): el titular independiente o tercero, y también el
 * operador de una empresa o de Agrocom. Solo el proveedor `propio` como titular queda fuera (Agrocom no tiene una
 * cuenta titular real).
 */

uses(TestCase::class);

const SD_TITULAR = 701;
const SD_OPERADOR = 702;

/** Un proveedor pendiente con todos sus documentos aprobados (para llegar a los pasos del dron). */
function sdMundo(string $tipo = 'independiente', bool $documentos = true): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_cancelaciones_table',
        'create_neg_mensajes_table',
        'create_neg_preferencias_table',
        'create_flo_dron_fotos_table',
    ]);

    foreach (['flo_dron_fotos', 'flo_equipos', 'flo_drones', 'ver_documentos', 'prv_operadores', 'prv_proveedores'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => SD_TITULAR, 'tipo' => $tipo, 'nombre' => 'Proveedor', 'telefono' => null, 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert(['id' => 11, 'proveedor_id' => 1, 'usuario_id' => SD_OPERADOR, 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora]);

    if ($documentos) {
        foreach (['selfie', 'cedula_anverso', 'cedula_reverso'] as $tipoDocumento) {
            sdDocumento('proveedor', 1, $tipoDocumento);
        }

        foreach (['selfie', 'cedula_anverso', 'cedula_reverso'] as $tipoDocumento) {
            sdDocumento('operador', 11, $tipoDocumento);
        }
    }
}

function sdDocumento(string $sujeto, int $id, string $tipo): void
{
    DB::table('ver_documentos')->insert(['sujeto_tipo' => $sujeto, 'sujeto_id' => $id, 'tipo' => $tipo, 'archivo_ref' => 'x.pdf', 'mime' => 'application/pdf', 'bytes' => 10, 'estado' => 'aprobado', 'subido_por' => SD_TITULAR, 'created_at' => now(), 'updated_at' => now()]);
}

function sdDron(): void
{
    DB::table('flo_drones')->insert(['id' => 1, 'dueno_proveedor_id' => 1, 'operador_proveedor_id' => 1, 'marca' => 'DJI', 'modelo' => 'T40', 'capacidad_tanque_l' => '40.00', 'estado' => 'pendiente', 'origen' => 'externo', 'created_at' => now(), 'updated_at' => now()]);
}

function sdFoto(string $estado = 'en_revision'): void
{
    DB::table('flo_dron_fotos')->insert(['dron_id' => 1, 'archivo' => 'foto.jpg', 'estado' => $estado, 'created_at' => now(), 'updated_at' => now()]);
}

/** @param  list<string>  $permisos */
function sdPaso(int $usuarioId, array $permisos): string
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

    $respuesta = app(MiProveedorController::class)->show(Request::create('/api/proveedores/mi'));

    return (string) json_decode((string) $respuesta->getContent(), true, 512, JSON_THROW_ON_ERROR)['siguiente_paso'];
}

test('los documentos que faltan van antes que el dron', function () {
    sdMundo('independiente', documentos: false);

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('subir_documentos');
});

test('con los documentos al día y sin dron, el independiente debe registrar el dron', function () {
    sdMundo();

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('registrar_dron');
});

test('un dron sin fotos, o solo con fotos rechazadas, pide subirlas', function () {
    sdMundo();
    sdDron();

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('subir_fotos_dron');

    sdFoto('rechazada');
    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('subir_fotos_dron');
});

test('con una sola foto subida, en revisión, espera la revisión', function () {
    sdMundo();
    sdDron();
    sdFoto();

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('en_revision');
});

test('con una sola foto aprobada, espera la revisión', function () {
    sdMundo();
    sdDron();
    sdFoto('aprobada');

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('en_revision');
});

test('el tercero que opera drones recorre los mismos pasos', function () {
    sdMundo('tercero');

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('registrar_dron');
});

test('Agrocom, proveedor propio, no recibe pasos de dron', function () {
    sdMundo('propio');

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('en_revision');
});

test('el operador de una empresa también recorre los pasos de dron', function () {
    sdMundo('tercero');

    expect(sdPaso(SD_OPERADOR, ['proveedores.cuenta.ver']))->toBe('registrar_dron');
});

test('el operador de Agrocom también recorre los pasos de dron', function () {
    sdMundo('propio');

    expect(sdPaso(SD_OPERADOR, ['proveedores.cuenta.ver']))->toBe('registrar_dron');
});

test('el operador de una empresa con el dron del proveedor ya aprobado no tiene paso de dron pendiente', function () {
    sdMundo('tercero');
    sdDron();
    sdFoto('aprobada');
    DB::table('flo_drones')->update(['estado' => 'aprobado']);
    DB::table('prv_operadores')->update(['estado' => 'aprobado']);

    expect(sdPaso(SD_OPERADOR, ['proveedores.cuenta.ver']))->toBe('listo');
});

test('un dron dado de baja no cuenta como dron registrado', function () {
    sdMundo();
    sdDron();
    DB::table('flo_drones')->update(['estado' => 'baja']);

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('registrar_dron');
});

/*
 * Un titular ya aprobado admite más de un dron (el equipo lo arma el sistema, ADR 0046 punto 26); si agrega uno nuevo y
 * todavía no tiene ninguno aprobado, el paso de dron vuelve aunque la cuenta en sí ya esté `aprobado`.
 */

test('un independiente ya aprobado sin ningún dron todavía debe registrar uno', function () {
    sdMundo();
    DB::table('prv_proveedores')->update(['estado' => 'aprobado']);

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('registrar_dron');
});

test('un independiente ya aprobado con un dron nuevo sin fotos debe subirlas', function () {
    sdMundo();
    sdDron();
    DB::table('prv_proveedores')->update(['estado' => 'aprobado']);

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('subir_fotos_dron');
});

test('un independiente ya aprobado con las fotos del dron nuevo subidas espera su revisión', function () {
    sdMundo();
    sdDron();
    sdFoto();
    DB::table('prv_proveedores')->update(['estado' => 'aprobado']);

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('esperar_revision_dron');
});

test('un independiente ya aprobado con su dron también aprobado no tiene paso de dron pendiente', function () {
    sdMundo();
    sdDron();
    sdFoto('aprobada');
    DB::table('flo_drones')->update(['estado' => 'aprobado']);
    DB::table('prv_proveedores')->update(['estado' => 'aprobado']);

    expect(sdPaso(SD_TITULAR, ['proveedores.cuenta.gestionar']))->toBe('listo');
});
