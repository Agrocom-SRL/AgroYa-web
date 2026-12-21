<?php

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Notificaciones\Infraestructura\Broadcast\CuentaActualizada;
use App\Dominios\Notificaciones\Infraestructura\EmitirCuentaActualizada;
use App\Dominios\Proveedores\Aplicacion\CambiarEsperaDeSujeto;
use App\Dominios\Proveedores\Aplicacion\RecordarDocumentosDeOperadores;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Contratos\LecturaDeDatosPropiosDelProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\OperadoresController;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Verificacion\Aplicacion\AnunciarDocumentosDeCuenta;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Cuenta «en espera» del operador, recordatorio de documentos y estado en vivo (ADR 0066) contra el ESQUEMA REAL (SQLite en memoria):
 * el panel pone y quita la espera con motivo, el operador deja de recibir avisos de solicitudes nuevas, «mis datos» lo dice con sus permisos,
 * el recordatorio sale cada tres días con tope y se detiene al subir todo, y los cambios se anuncian por el canal privado de la cuenta.
 */

uses(TestCase::class);

const CE_TITULAR = 801;
const CE_OPERADOR = 802;
const CE_ADMIN = 900;
const CE_OPERADOR_ID = 11;

/** @var list<string> permisos que concede la autorización de la prueba */
function cePermisos(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
        // `ResolverAprobacion` aprueba a este operador (destino `aprobado`): el oyente de `Flota` que
        // cascadea sus drones pendientes reacciona al evento real, así que la tabla tiene que existir aunque
        // esta prueba no tenga ningún dron (ADR 0101).
        'create_flo_drones_table', 'create_flo_equipos_table', 'create_flo_dron_fotos_table', 'create_flo_dron_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => CE_TITULAR, 'tipo' => 'tercero', 'razon_social' => 'Proveedor', 'documento_fiscal' => '1111', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert([
        'id' => CE_OPERADOR_ID, 'proveedor_id' => 1, 'usuario_id' => CE_OPERADOR, 'licencia_numero' => 'RPA-1', 'licencia_vence' => '2027-12-31', 'categoria_habilitacion' => 'RPAS',
        'estado' => 'aprobado', 'verificada_por_oficina_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    Event::fake([AvisoDeSujeto::class, EstadoDeCuentaCambio::class, CuentaActualizada::class]);

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, cePermisos(), true);
        }

        public function cascara(Request $request): array
        {
            return [];
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/panel';
        }
    });

    app()->instance(RestriccionesDeCuenta::class, new class implements RestriccionesDeCuenta
    {
        public function exigirSinRestriccion(int $usuarioId): void {}

        public function restriccionVigente(int $usuarioId): ?array
        {
            return null;
        }

        public function tienePrioridadBaja(int $usuarioId): bool
        {
            return false;
        }

        public function resumenDeLaCuenta(int $usuarioId): array
        {
            return ['puntos_90d' => 0, 'nivel' => 'ninguno', 'restriccion' => null];
        }
    });

    cePermisos(['proveedores.operador.suspender']);

    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => CE_ADMIN, 'name' => 'Oficina']), 'interno');
});

function ceOperador(): object
{
    return DB::table('prv_operadores')->where('id', CE_OPERADOR_ID)->first();
}

/** El primer error de un campo en la sesión de la última respuesta. */
function ceError(string $campo): ?string
{
    return session('errors')?->getBag('default')->first($campo);
}

function ceDocumento(string $tipo, string $estado): void
{
    DB::table('ver_documentos')->insert(['sujeto_tipo' => 'operador', 'sujeto_id' => CE_OPERADOR_ID, 'tipo' => $tipo, 'archivo_ref' => 'x.jpg', 'mime' => 'image/jpeg', 'bytes' => 10, 'estado' => $estado, 'subido_por' => CE_OPERADOR, 'created_at' => now(), 'updated_at' => now()]);
}

// ── Panel: poner y quitar de espera ──────────────────────────────────────────

test('el panel pone al operador en espera con motivo, queda quién y cuándo, y avisa a la cuenta y a la app abierta', function () {
    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'poner', 'motivo' => '  Documentos dudosos  '])->assertRedirect();

    $operador = ceOperador();
    expect($operador->en_espera_desde)->not->toBeNull()
        ->and((int) $operador->en_espera_por)->toBe(CE_ADMIN)
        ->and($operador->en_espera_motivo)->toBe('Documentos dudosos')
        // No es un bloqueo: la aprobación no cambia.
        ->and($operador->estado)->toBe('aprobado');

    Event::assertDispatched(AvisoDeSujeto::class, fn (AvisoDeSujeto $aviso) => $aviso->tipo === 'cuenta_en_espera' && $aviso->usuarios === [CE_OPERADOR] && $aviso->sujetoTipo === 'operador' && $aviso->parametros['motivo'] === 'Documentos dudosos');
    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->usuarioId === CE_OPERADOR && $hecho->motivo === EstadoDeCuentaCambio::EN_ESPERA && $hecho->enEspera);
    // Queda en la bitácora de la plataforma (antes/después), con quién lo hizo.
    $bitacora = DB::table('plt_bitacoras')->where('tabla', 'prv_operadores')->where('registro_id', CE_OPERADOR_ID)->where('accion', 'actualizado')->get();
    expect($bitacora->contains(fn ($fila) => (int) $fila->usuario_id === CE_ADMIN && str_contains((string) $fila->despues, 'Documentos dudosos')))->toBeTrue();
});

test('el panel quita al operador de espera con motivo y vuelve a avisar', function () {
    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'poner', 'motivo' => 'Revisión'])->assertRedirect();
    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'quitar', 'motivo' => 'Todo en orden'])->assertRedirect();

    expect(ceOperador()->en_espera_desde)->toBeNull()
        ->and(ceOperador()->en_espera_motivo)->toBeNull();
    Event::assertDispatched(AvisoDeSujeto::class, fn (AvisoDeSujeto $aviso) => $aviso->tipo === 'cuenta_fuera_de_espera' && $aviso->parametros['motivo'] === 'Todo en orden');
    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->motivo === EstadoDeCuentaCambio::FUERA_DE_ESPERA && ! $hecho->enEspera);
});

test('el listado de operadores filtra a los que están en espera', function () {
    DB::table('prv_operadores')->insert([
        'id' => 12, 'proveedor_id' => 1, 'usuario_id' => 803, 'licencia_numero' => 'RPA-2', 'licencia_vence' => '2027-12-31', 'categoria_habilitacion' => 'RPAS',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    cePermisos(['proveedores.operador.suspender', 'proveedores.operador.ver']);
    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'poner', 'motivo' => 'Revisión'])->assertRedirect();

    $listado = fn (array $query): array => app(OperadoresController::class)
        ->index(Request::create('/panel/cuentas/operadores', 'GET', $query), app(LecturaCuentas::class))
        ->getData()['operadores']->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();

    expect($listado(['en_espera' => '1']))->toBe([CE_OPERADOR_ID])
        ->and($listado([]))->toEqualCanonicalizing([CE_OPERADOR_ID, 12]);
});

test('sin motivo no se pone ni se quita, y poner dos veces o quitar sin espera se rechaza', function () {
    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'poner', 'motivo' => '   ']);
    expect(ceError('motivo'))->not->toBeEmpty();
    expect(ceOperador()->en_espera_desde)->toBeNull();

    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'quitar', 'motivo' => 'x']);
    expect(ceError('aprobacion'))->toBe('La cuenta no está en espera.');

    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'poner', 'motivo' => 'Primera']);
    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'poner', 'motivo' => 'Segunda']);
    expect(ceError('aprobacion'))->toBe('La cuenta ya está en espera.');

    expect(ceOperador()->en_espera_motivo)->toBe('Primera');
});

test('sin el permiso de suspender el panel responde 403 y no cambia nada', function () {
    cePermisos(['proveedores.operador.ver']);

    $this->post(route('panel.cuentas.operadores.espera', CE_OPERADOR_ID), ['accion' => 'poner', 'motivo' => 'Revisión'])->assertForbidden();

    expect(ceOperador()->en_espera_desde)->toBeNull();
});

test('el titular del proveedor también se pone en espera, y el proveedor propio sin cuenta no', function () {
    $this->post(route('panel.cuentas.proveedores.espera', 1), ['accion' => 'poner', 'motivo' => 'Revisión'])->assertForbidden();

    cePermisos(['proveedores.proveedor.suspender']);
    $this->post(route('panel.cuentas.proveedores.espera', 1), ['accion' => 'poner', 'motivo' => 'Revisión'])->assertRedirect();

    expect(DB::table('prv_proveedores')->where('id', 1)->value('en_espera_desde'))->not->toBeNull();

    DB::table('prv_proveedores')->insert(['id' => 2, 'usuario_titular_id' => null, 'tipo' => 'propio', 'razon_social' => 'Agrocom', 'documento_fiscal' => '2222', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    $this->post(route('panel.cuentas.proveedores.espera', 2), ['accion' => 'poner', 'motivo' => 'Revisión']);
    expect(ceError('aprobacion'))->toContain('no tiene una cuenta');
});

// ── Lo que cambia y lo que no ────────────────────────────────────────────────

test('en espera no recibe avisos de solicitudes nuevas, pero la cuenta sigue aprobada y sin bloqueo', function () {
    $lectura = app(LecturaProveedores::class);
    expect($lectura->usuariosParaAvisoDeNuevasSolicitudes(1))->toContain(CE_OPERADOR)->toContain(CE_TITULAR)
        ->and($lectura->esperaDeLaCuenta(CE_OPERADOR))->toBeNull();

    app(CambiarEsperaDeSujeto::class)->poner(TipoSujetoProveedor::Operador, CE_OPERADOR_ID, 'Revisión', CE_ADMIN);

    expect($lectura->usuariosParaAvisoDeNuevasSolicitudes(1))->not->toContain(CE_OPERADOR)->toContain(CE_TITULAR)
        ->and($lectura->esperaDeLaCuenta(CE_OPERADOR)->motivo)->toBe('Revisión')
        // Los avisos de lo que ya negocia siguen llegando a todos.
        ->and($lectura->usuariosDeAviso(1))->toContain(CE_OPERADOR);

    app(CambiarEsperaDeSujeto::class)->quitar(TipoSujetoProveedor::Operador, CE_OPERADOR_ID, 'Listo', CE_ADMIN);

    expect($lectura->usuariosParaAvisoDeNuevasSolicitudes(1))->toContain(CE_OPERADOR);
});

test('«mis datos» del operador trae la espera y los permisos calculados por el servidor', function () {
    $lectura = app(LecturaDeDatosPropiosDelProveedor::class);

    expect($lectura->de(CE_OPERADOR))->toMatchObject(['recibeSolicitudes' => true, 'enEsperaDesde' => null, 'verificadaPorOficina' => true]);

    app(CambiarEsperaDeSujeto::class)->poner(TipoSujetoProveedor::Operador, CE_OPERADOR_ID, 'Revisión', CE_ADMIN);

    expect($lectura->de(CE_OPERADOR))->toMatchObject(['recibeSolicitudes' => false, 'enEsperaMotivo' => 'Revisión', 'estado' => 'aprobado'])
        ->and($lectura->de(CE_OPERADOR)->enEsperaDesde)->not->toBeNull();

    DB::table('prv_operadores')->where('id', CE_OPERADOR_ID)->update(['estado' => 'pendiente', 'en_espera_desde' => null]);

    expect($lectura->de(CE_OPERADOR)->recibeSolicitudes)->toBeFalse();
});

// ── Recordatorio de documentos ───────────────────────────────────────────────

test('al aprobar por la oficina sale el primer recordatorio y la app abierta se entera', function () {
    DB::table('prv_operadores')->where('id', CE_OPERADOR_ID)->update(['estado' => 'pendiente', 'verificada_por_oficina_en' => null]);

    app(ResolverAprobacion::class)->ejecutar(TipoSujetoProveedor::Operador, CE_OPERADOR_ID, AccionAprobacion::Aprobar, CE_ADMIN, motivoDeLaOficina: 'Vino a la oficina');

    Event::assertDispatched(AvisoDeSujeto::class, fn (AvisoDeSujeto $aviso) => $aviso->tipo === 'documentos_pendientes' && $aviso->claveEvento === 'documentos_pendientes:operador-'.CE_OPERADOR_ID.':1' && $aviso->usuarios === [CE_OPERADOR]);
    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->motivo === EstadoDeCuentaCambio::APROBACION && $hecho->estado === 'aprobado' && ! $hecho->documentosCompletos);
    expect((int) ceOperador()->recordatorios_documentos)->toBe(1);
});

test('el recordatorio periódico es idempotente, sale cada tres días y se detiene en el máximo', function () {
    $inicio = Carbon::parse('2026-12-10 09:00:00');
    $recordar = app(RecordarDocumentosDeOperadores::class);

    expect($recordar->ejecutar($inicio))->toBe(1)
        // Corrido otra vez el mismo día: nada se repite.
        ->and($recordar->ejecutar($inicio))->toBe(0)
        ->and($recordar->ejecutar($inicio->copy()->addDays(2)))->toBe(0)
        ->and($recordar->ejecutar($inicio->copy()->addDays(3)))->toBe(1)
        ->and((int) ceOperador()->recordatorios_documentos)->toBe(2);

    foreach ([6, 9, 12] as $dias) {
        $recordar->ejecutar($inicio->copy()->addDays($dias));
    }

    expect((int) ceOperador()->recordatorios_documentos)->toBe(5)
        ->and($recordar->ejecutar($inicio->copy()->addDays(30)))->toBe(0);
    Event::assertDispatchedTimes(AvisoDeSujeto::class, 5);
});

test('el recordatorio se detiene cuando ya no queda nada por subir, aunque esté en revisión', function () {
    $inicio = Carbon::parse('2026-12-10 09:00:00');
    $recordar = app(RecordarDocumentosDeOperadores::class);

    ceDocumento('selfie', 'aprobado');
    ceDocumento('cedula_anverso', 'en_revision');
    expect($recordar->ejecutar($inicio))->toBe(1);

    ceDocumento('cedula_reverso', 'en_revision');

    expect($recordar->ejecutar($inicio->copy()->addDays(10)))->toBe(0);
});

test('un operador aprobado sin marca de la oficina no recibe recordatorios', function () {
    DB::table('prv_operadores')->where('id', CE_OPERADOR_ID)->update(['verificada_por_oficina_en' => null]);

    expect(app(RecordarDocumentosDeOperadores::class)->ejecutar(Carbon::parse('2026-12-10 09:00:00')))->toBe(0);
});

test('el comando programado recuerda y el scheduler lo incluye', function () {
    $this->artisan('proveedores:recordar-documentos')->expectsOutputToContain('Recordatorios a operadores: 1')->assertSuccessful();

    $comandos = collect(app(Schedule::class)->events())->map(fn ($evento) => (string) $evento->command)->implode("\n");
    expect($comandos)->toContain('proveedores:recordar-documentos')->toContain('solicitudes:recordar-documentos');
});

// ── Estado en vivo ───────────────────────────────────────────────────────────

test('al subir lo último que falta se anuncia que los documentos están completos', function () {
    ceDocumento('selfie', 'aprobado');
    ceDocumento('cedula_anverso', 'en_revision');

    app(AnunciarDocumentosDeCuenta::class)->ejecutar(TipoSujeto::Operador, CE_OPERADOR_ID);
    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->motivo === EstadoDeCuentaCambio::DOCUMENTOS && ! $hecho->documentosCompletos);

    ceDocumento('cedula_reverso', 'en_revision');
    app(AnunciarDocumentosDeCuenta::class)->ejecutar(TipoSujeto::Operador, CE_OPERADOR_ID);

    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->usuarioId === CE_OPERADOR && $hecho->documentosCompletos);
});

test('el cambio de estado sale por el canal privado de la cuenta con un payload mínimo', function () {
    (new EmitirCuentaActualizada)->handle(new EstadoDeCuentaCambio(CE_OPERADOR, EstadoDeCuentaCambio::EN_ESPERA, 'aprobado', true, false));

    Event::assertDispatched(CuentaActualizada::class, function (CuentaActualizada $evento): bool {
        $canales = array_map(fn ($canal) => $canal->name, $evento->broadcastOn());

        return $canales === ['private-usuario.'.CE_OPERADOR]
            && $evento->broadcastAs() === 'cuenta.actualizada'
            && array_keys($evento->broadcastWith()) === ['motivo', 'estado', 'en_espera', 'documentos_completos', 'ocurrido_en']
            && $evento->broadcastWith()['en_espera'] === true;
    });
});
