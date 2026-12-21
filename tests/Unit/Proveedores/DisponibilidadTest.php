<?php

use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\MiProveedorController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Api\OperadoresController;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\CambiarDisponibilidadRequest;
use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Disponibilidad del proveedor (ADR 0045, punto 8): un interruptor manual por cuenta (`disponible`,
 * `ocupado`, `en_trabajo`), con fecha y autor. La propia cuenta lo cambia (el titular el del proveedor;
 * el operador de una empresa el suyo) y el encargado puede marcar a un operador suyo. Quien no está
 * disponible no recibe avisos de nuevas solicitudes (ni los operadores de una empresa que se marca
 * ocupada), pero sigue viendo el mapa; y volver a «disponible» no genera avisos atrasados.
 *
 * Mundo: proveedor 1 (tercero, titular 401, operadores 411 y 412); proveedor 2 (titular 402, operador 421);
 * proveedor 3 (independiente, titular 403 que es a la vez operador 431).
 */

uses(TestCase::class);

const DS_TITULAR = 401;
const DS_OPERADOR = 411;
const DS_OPERADOR_B = 412;
const DS_TITULAR_AJENO = 402;
const DS_OPERADOR_AJENO = 421;
const DS_INDEPENDIENTE = 403;
const DS_CLIENTE = 499;

function dsMundo(): void
{
    Esquema::migrar([
        'create_sec_usuarios_table',
        'create_plt_bitacoras_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_sec_usuario_preferencias_table',
        'create_neg_preferencias_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_neg_ofertas_table',
        'create_neg_cancelaciones_table',
        'create_neg_mensajes_table',
        'create_flo_dron_fotos_table',
    ]);

    foreach (['ver_documentos', 'prv_operadores', 'prv_proveedores'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));
    $ahora = now();

    DB::table('prv_proveedores')->insert([
        ['id' => 1, 'usuario_titular_id' => DS_TITULAR, 'tipo' => 'tercero', 'razon_social' => 'Empresa Uno', 'documento_fiscal' => '1', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 2, 'usuario_titular_id' => DS_TITULAR_AJENO, 'tipo' => 'tercero', 'razon_social' => 'Empresa Dos', 'documento_fiscal' => '2', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 3, 'usuario_titular_id' => DS_INDEPENDIENTE, 'tipo' => 'independiente', 'razon_social' => 'Independiente', 'documento_fiscal' => '3', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);

    foreach ([[11, 1, DS_OPERADOR], [12, 1, DS_OPERADOR_B], [21, 2, DS_OPERADOR_AJENO], [31, 3, DS_INDEPENDIENTE]] as [$id, $proveedor, $usuario]) {
        DB::table('prv_operadores')->insert(['id' => $id, 'proveedor_id' => $proveedor, 'usuario_id' => $usuario, 'licencia_numero' => "RPA-{$id}", 'licencia_vence' => '2027-12-31', 'categoria_habilitacion' => 'RPAS', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    }

    app()->instance(LecturaEquipos::class, new class implements LecturaEquipos
    {
        public function aptosDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }

        public function equiposDeCuenta(int $usuarioId, bool $soloVigentes = true, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }

        public function tieneEquipoApto(int $proveedorId, ?DateTimeImmutable $hoy = null): bool
        {
            return true;
        }

        public function vigentesDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }
    });
}

/** @param  list<string>  $permisos */
function dsComo(int $usuarioId, array $permisos): void
{
    app('auth')->forgetGuards();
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
}

/** Un `PUT` ya validado por el request real, como lo recibiría el controlador. */
function dsPeticion(mixed $valor): CambiarDisponibilidadRequest
{
    $peticion = CambiarDisponibilidadRequest::create('/api/proveedores/mi/disponibilidad', 'PUT', ['disponibilidad' => $valor]);
    $peticion->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

    return $peticion;
}

/** @param  list<string>  $permisos */
function dsMiCambio(int $usuarioId, array $permisos, mixed $valor): JsonResponse
{
    dsComo($usuarioId, $permisos);

    return app(MiProveedorController::class)->cambiarDisponibilidad(dsPeticion($valor));
}

function dsOperadorCambio(int $titularId, int $operadorId, mixed $valor, array $permisos = ['proveedores.cuenta.gestionar']): JsonResponse
{
    dsComo($titularId, $permisos);

    return app(OperadoresController::class)->cambiarDisponibilidad(dsPeticion($valor), $operadorId);
}

/** @return array<string, mixed> */
function dsCuerpo(JsonResponse $respuesta): array
{
    return json_decode((string) $respuesta->getContent(), true, 512, JSON_THROW_ON_ERROR);
}

function dsEstatus(callable $accion): int
{
    try {
        $respuesta = $accion();

        return $respuesta instanceof JsonResponse ? $respuesta->getStatusCode() : 200;
    } catch (HttpException $excepcion) {
        return $excepcion->getStatusCode();
    } catch (ValidationException) {
        return 422;
    }
}

function dsFila(string $tabla, int $id): object
{
    return DB::table($tabla)->find($id);
}

/** @return list<int> */
function dsAvisables(int $proveedorId): array
{
    return app(LecturaProveedores::class)->usuariosParaAvisoDeNuevasSolicitudes($proveedorId);
}

test('todo proveedor y operador nace disponible, sin fecha ni autor del cambio', function () {
    dsMundo();

    expect(dsFila('prv_proveedores', 1)->disponibilidad)->toBe('disponible')
        ->and(dsFila('prv_proveedores', 1)->disponibilidad_cambiada_en)->toBeNull()
        ->and(dsFila('prv_operadores', 11)->disponibilidad)->toBe('disponible')
        ->and(dsFila('prv_operadores', 11)->disponibilidad_cambiada_por)->toBeNull();
});

test('el titular cambia la disponibilidad de su proveedor y queda la fecha y el autor', function () {
    dsMundo();
    $respuesta = dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], 'ocupado');
    $disponibilidad = dsCuerpo($respuesta)['disponibilidad'];

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($disponibilidad['valor'])->toBe('ocupado')
        ->and($disponibilidad['cambiada_por_usuario_id'])->toBe(DS_TITULAR)
        ->and($disponibilidad['cambiada_por_propia'])->toBeTrue()
        ->and($disponibilidad['cambiada_en'])->not->toBeNull()
        ->and(dsFila('prv_proveedores', 1)->disponibilidad)->toBe('ocupado')
        ->and((int) dsFila('prv_proveedores', 1)->disponibilidad_cambiada_por)->toBe(DS_TITULAR)
        // El operador de la empresa no cambia de fila: su interruptor es suyo.
        ->and(dsFila('prv_operadores', 11)->disponibilidad)->toBe('disponible')
        // La proveedor ajeno no se toca.
        ->and(dsFila('prv_proveedores', 2)->disponibilidad)->toBe('disponible');

    expect(dsCuerpo(dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], 'en_trabajo'))['disponibilidad']['valor'])->toBe('en_trabajo');
});

test('el operador de una empresa cambia solo el suyo, con el permiso de disponibilidad propia', function () {
    dsMundo();
    $respuesta = dsMiCambio(DS_OPERADOR, ['proveedores.disponibilidad.gestionar', 'proveedores.cuenta.ver'], 'ocupado');

    expect(dsCuerpo($respuesta)['disponibilidad']['cambiada_por_propia'])->toBeTrue()
        ->and(dsFila('prv_operadores', 11)->disponibilidad)->toBe('ocupado')
        ->and((int) dsFila('prv_operadores', 11)->disponibilidad_cambiada_por)->toBe(DS_OPERADOR)
        ->and(dsFila('prv_operadores', 12)->disponibilidad)->toBe('disponible')
        ->and(dsFila('prv_proveedores', 1)->disponibilidad)->toBe('disponible');
});

test('sin permiso es 403, una cuenta sin proveedor es 404 y un valor inválido es 422', function () {
    dsMundo();

    expect(dsEstatus(fn () => dsMiCambio(DS_CLIENTE, ['solicitudes.solicitud.gestionar'], 'ocupado')))->toBe(403)
        ->and(dsEstatus(fn () => dsMiCambio(DS_CLIENTE, ['proveedores.disponibilidad.gestionar'], 'ocupado')))->toBe(404)
        ->and(dsEstatus(fn () => dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], 'vacaciones')))->toBe(422)
        ->and(dsEstatus(fn () => dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], null)))->toBe(422)
        ->and(dsFila('prv_proveedores', 1)->disponibilidad)->toBe('disponible');
});

test('el encargado marca a un operador suyo y la respuesta dice que lo cambió otra cuenta', function () {
    dsMundo();
    $respuesta = dsOperadorCambio(DS_TITULAR, 11, 'ocupado');
    $operador = dsCuerpo($respuesta)['operador'];

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($operador['id'])->toBe(11)
        ->and($operador['disponibilidad']['valor'])->toBe('ocupado')
        ->and($operador['disponibilidad']['cambiada_por_usuario_id'])->toBe(DS_TITULAR)
        ->and($operador['disponibilidad']['cambiada_por_propia'])->toBeFalse()
        ->and(dsFila('prv_operadores', 11)->disponibilidad)->toBe('ocupado')
        ->and(dsFila('prv_operadores', 12)->disponibilidad)->toBe('disponible');
});

test('un operador de otro proveedor es 404 y quien no gestiona un proveedor es 403', function () {
    dsMundo();

    expect(dsEstatus(fn () => dsOperadorCambio(DS_TITULAR, 21, 'ocupado')))->toBe(404)
        ->and(dsEstatus(fn () => dsOperadorCambio(DS_TITULAR, 9999, 'ocupado')))->toBe(404)
        ->and(dsEstatus(fn () => dsOperadorCambio(DS_OPERADOR, 12, 'ocupado', ['proveedores.disponibilidad.gestionar', 'proveedores.cuenta.ver'])))->toBe(403)
        ->and(dsEstatus(fn () => dsOperadorCambio(DS_CLIENTE, 11, 'ocupado')))->toBe(404)
        ->and(dsEstatus(fn () => dsOperadorCambio(DS_TITULAR, 11, 'quizas')))->toBe(422)
        ->and(dsFila('prv_operadores', 21)->disponibilidad)->toBe('disponible')
        ->and(dsFila('prv_operadores', 11)->disponibilidad)->toBe('disponible');
});

test('gana el último cambio entre el encargado y el operador, y GET /proveedores/mi dice quién lo hizo', function () {
    dsMundo();
    dsOperadorCambio(DS_TITULAR, 11, 'ocupado');

    dsComo(DS_OPERADOR, ['proveedores.cuenta.ver']);
    $vista = dsCuerpo(app(MiProveedorController::class)->show(Request::create('/api/proveedores/mi')));

    expect($vista['disponibilidad']['valor'])->toBe('ocupado')
        ->and($vista['disponibilidad']['cambiada_por_propia'])->toBeFalse()
        ->and($vista['disponibilidad_empresa']['valor'])->toBe('disponible');

    dsMiCambio(DS_OPERADOR, ['proveedores.disponibilidad.gestionar'], 'disponible');
    dsComo(DS_OPERADOR, ['proveedores.cuenta.ver']);
    $despues = dsCuerpo(app(MiProveedorController::class)->show(Request::create('/api/proveedores/mi')));

    expect($despues['disponibilidad']['valor'])->toBe('disponible')
        ->and($despues['disponibilidad']['cambiada_por_propia'])->toBeTrue();

    dsComo(DS_TITULAR, ['proveedores.cuenta.gestionar']);
    $titular = dsCuerpo(app(MiProveedorController::class)->show(Request::create('/api/proveedores/mi')));

    expect($titular['proveedor']['disponibilidad']['valor'])->toBe('disponible')
        ->and($titular['disponibilidad']['cambiada_por_usuario_id'])->toBeNull();
});

test('a las cuentas no disponibles no se les avisa de nuevas solicitudes; a las disponibles sí', function () {
    dsMundo();

    expect(dsAvisables(1))->toBe([DS_TITULAR, DS_OPERADOR, DS_OPERADOR_B]);

    // Un operador ocupado silencia solo al operador.
    dsOperadorCambio(DS_TITULAR, 11, 'ocupado');
    expect(dsAvisables(1))->toBe([DS_TITULAR, DS_OPERADOR_B]);

    // «En trabajo» tiene el mismo efecto que «ocupado».
    dsMiCambio(DS_OPERADOR_B, ['proveedores.disponibilidad.gestionar'], 'en_trabajo');
    expect(dsAvisables(1))->toBe([DS_TITULAR]);

    // La empresa ocupada no avisa a ningún operador suyo, aunque alguno esté disponible.
    dsOperadorCambio(DS_TITULAR, 11, 'disponible');
    dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], 'ocupado');
    expect(dsAvisables(1))->toBe([])
        ->and(dsAvisables(2))->toBe([DS_TITULAR_AJENO, DS_OPERADOR_AJENO]);

    // Los asuntos del proveedor (ofertas, mensajes) siguen llegando a todos: el interruptor solo calla las nuevas solicitudes.
    expect(app(LecturaProveedores::class)->usuariosDeAviso(1))->toBe([DS_TITULAR, DS_OPERADOR, DS_OPERADOR_B]);
});

test('el independiente, que es a la vez titular y operador, se rige por el interruptor del proveedor', function () {
    dsMundo();

    expect(dsAvisables(3))->toBe([DS_INDEPENDIENTE]);

    // El de su fila de operador no cuenta: manda el del proveedor.
    DB::table('prv_operadores')->where('id', 31)->update(['disponibilidad' => 'ocupado']);
    expect(dsAvisables(3))->toBe([DS_INDEPENDIENTE]);

    dsMiCambio(DS_INDEPENDIENTE, ['proveedores.cuenta.gestionar'], 'ocupado');
    expect(dsAvisables(3))->toBe([]);
});

test('volver a «disponible» no genera avisos atrasados: cambiar el interruptor no emite ningún aviso', function () {
    dsMundo();
    Event::fake([AvisoDeNegociacion::class]);

    dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], 'ocupado');
    dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], 'disponible');
    dsOperadorCambio(DS_TITULAR, 11, 'ocupado');
    dsOperadorCambio(DS_TITULAR, 11, 'disponible');

    Event::assertNotDispatched(AvisoDeNegociacion::class);
    expect(dsAvisables(1))->toBe([DS_TITULAR, DS_OPERADOR, DS_OPERADOR_B]);
});

test('el cambio queda en la bitácora de auditoría', function () {
    dsMundo();
    dsMiCambio(DS_TITULAR, ['proveedores.cuenta.gestionar'], 'ocupado');

    $registro = DB::table('plt_bitacoras')->where('tabla', 'prv_proveedores')->where('registro_id', 1)->latest('id')->first();

    expect($registro)->not->toBeNull()
        ->and(json_decode((string) $registro->despues, true)['disponibilidad'])->toBe('ocupado')
        ->and(json_decode((string) $registro->antes, true)['disponibilidad'])->toBe('disponible');
});

test('el permiso de cambiar la propia disponibilidad lo tienen el proveedor y el operador, no el cliente', function () {
    $de = fn (string $lista): array => config('permisos_app.'.$lista);
    $catalogo = new ReflectionClass(SeguridadSeeder::class);

    expect($de('operador'))->toContain('proveedores.disponibilidad.gestionar')
        ->and($de('proveedor'))->toContain('proveedores.disponibilidad.gestionar')
        ->and($de('cliente'))->not->toContain('proveedores.disponibilidad.gestionar')
        ->and($catalogo->getReflectionConstant('PERMISOS')->getValue())->toHaveKey('proveedores.disponibilidad.gestionar');
});
