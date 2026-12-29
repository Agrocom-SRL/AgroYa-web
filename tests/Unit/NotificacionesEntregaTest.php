<?php

use App\Dominios\Calificaciones\Contratos\Eventos\CalificacionRegistrada;
use App\Dominios\Calificaciones\Contratos\Eventos\CalificacionReportada;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Contratos\Eventos\MensajeDelAdministradorEnviado;
use App\Dominios\Compartido\Contratos\Eventos\SolicitudDeCambioDeDatosResuelta;
use App\Dominios\Compartido\Dominio\Excepciones\BorradoFisicoNoPermitido;
use App\Dominios\Compartido\Infraestructura\Eloquent\Bitacora;
use App\Dominios\Compartido\Infraestructura\Eloquent\ModoSoloLectura;
use App\Dominios\Flota\Contratos\Eventos\DronEnviadoARevision;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatAbierto;
use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatRevisado;
use App\Dominios\Notificaciones\Aplicacion\AbrirNotificacion;
use App\Dominios\Notificaciones\Aplicacion\ArmarPush;
use App\Dominios\Notificaciones\Aplicacion\CorreoAlAdministrador;
use App\Dominios\Notificaciones\Aplicacion\DispositivosPush;
use App\Dominios\Notificaciones\Aplicacion\EntregarNotificacion;
use App\Dominios\Notificaciones\Aplicacion\MarcarTodasLeidas;
use App\Dominios\Notificaciones\Aplicacion\PreferenciasDeAvisos;
use App\Dominios\Notificaciones\Aplicacion\ReglasDeNotificacion;
use App\Dominios\Notificaciones\Aplicacion\ResolverDestinatarios;
use App\Dominios\Notificaciones\Contratos\LecturaNotificaciones;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\DestinoDeNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;
use App\Dominios\Notificaciones\Infraestructura\EntregarNotificacionDelEvento;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Web\NotificacionesController;
use App\Dominios\Operaciones\Contratos\Eventos\TrabajoCerrado;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoAbierto;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoApelado;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoConRespuesta;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoRespondido;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoResuelto;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\Eventos\CambioDeDatosSolicitado;
use App\Dominios\Seguridad\Contratos\Eventos\EliminacionDeCuentaFallida;
use App\Dominios\Seguridad\Contratos\LecturaUsuariosPorRol;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Presentacion\CascaraPanel;
use App\Dominios\Solicitudes\Contratos\Eventos\ClienteAvisadoPorCalificacion;
use App\Dominios\Solicitudes\Contratos\Eventos\ClienteRegistrado;
use App\Dominios\Soporte\Contratos\Eventos\TicketConRespuesta;
use App\Dominios\Soporte\Contratos\Eventos\TicketCreado;
use App\Dominios\Soporte\Contratos\Eventos\TicketReabierto;
use App\Dominios\Soporte\Contratos\Eventos\TicketRespondido;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoPorVencer;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoRechazado;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoVencido;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/*
 * Tarea 141 (ADR 0025) — las garantías del motor que necesitan base de datos,
 * contra el ESQUEMA REAL (las migraciones de seguridad, de la bitácora y de
 * `ntf_notificaciones`, en SQLite en memoria) y las clases reales (casos de
 * uso, listener, lectura, controlador):
 *
 *   1. IDEMPOTENCIA: el mismo evento no genera avisos duplicados aunque el
 *      listener corra dos veces (invariante 1 aplicada al evento), ni resucita
 *      uno dado de baja, y la unicidad de la base es la red de seguridad.
 *   2. AISLAMIENTO: una cuenta ve, abre y marca solo lo suyo — nunca lo de
 *      otra (el caso del portal del invariante 5, aplicado a las cuentas).
 *   3. Por rol ASIGNADO, no por rol activo (invariante 10): una notificación no
 *      es un permiso.
 *   4. Un fallo al avisar no rompe la operación de negocio; quien dispara el
 *      hecho no se avisa a sí mismo.
 *   5. Soft delete y bitácora como todo modelo de dominio (invariantes 8 y 9).
 *   6. La garantía es de código: ninguna lectura del modelo sale sin
 *      `deUsuario()`, y nada fuera del módulo toca `Notificacion`.
 */

uses(TestCase::class);

/**
 * Crea, con las migraciones reales, las tablas que el motor necesita.
 * Cualquier error de una migración (una columna nueva sin default, por
 * ejemplo) rompe la prueba, como debe.
 */
function ntfEsquema(): void
{
    Schema::disableForeignKeyConstraints();

    $migraciones = [
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_roles_table',
        'create_sec_usuario_roles_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_ntf_notificaciones_table',
    ];

    // Cada archivo se incluye una sola vez por proceso: la migración es una clase anónima.
    static $instancias = [];

    foreach ($migraciones as $nombre) {
        $archivos = glob(database_path("migrations/*_{$nombre}.php")) ?: [];

        if (count($archivos) !== 1) {
            throw new RuntimeException("Se esperaba exactamente una migración {$nombre}.");
        }

        $instancias[$archivos[0]] ??= require $archivos[0];

        $instancias[$archivos[0]]->up();
    }
}

beforeEach(function () {
    ntfEsquema();

    // El listener atrapa y REPORTA cualquier error para no romper la operación de negocio; sin esto un
    // fallo real del reparto pasaría en silencio y la prueba solo vería «no se creó nada».
    Exceptions::fake();
    $this->esperaErroresReportados = false;
});

afterEach(function () {
    if (! $this->esperaErroresReportados) {
        Exceptions::assertNothingReported();
    }
});

/** @param  array<string, mixed>  $extra */
function ntfRol(string $nombre, array $extra = []): int
{
    $ahora = now();

    return DB::table('sec_roles')->insertGetId([
        'name' => $nombre, 'description' => $nombre, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora, ...$extra,
    ]);
}

/**
 * @param  list<int>  $roles
 * @param  array<string, mixed>  $extra
 */
function ntfCuenta(array $roles = [], array $extra = []): SecUser
{
    static $secuencia = 0;
    $secuencia++;
    $ahora = now();

    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => "Cuenta {$secuencia}",
        'username' => "cuenta.{$secuencia}",
        'password' => 'no-se-usa',
        'type' => TipoUsuario::Interno->value,
        'state' => true,
        'created_at' => $ahora,
        'updated_at' => $ahora,
        ...$extra,
    ]);

    foreach ($roles as $rolId) {
        DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => $rolId, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }

    return SecUser::withTrashed()->findOrFail($id);
}

function ntfAviso(int $usuarioId, string $clave, array $extra = []): Notificacion
{
    return Notificacion::create([
        'usuario_id' => $usuarioId,
        'tipo' => TipoNotificacion::TrabajoCerrado,
        'clave_evento' => $clave,
        'parametros' => ['cliente' => 'Cliente', 'hectareas' => '10,00'],
        'recurso_tipo' => RecursoNotificable::Trabajo,
        'recurso_id' => 1,
        ...$extra,
    ]);
}

// ── 1. Idempotencia ─────────────────────────────────────────────────────────

test('el mismo evento repartido dos veces por el listener no genera avisos duplicados', function () {
    $encargado = ntfCuenta([ntfRol('administrador')]);
    $evento = new TrabajoCerrado(12, 12, '100');

    event($evento);
    event($evento);

    $avisos = Notificacion::query()->deUsuario($encargado->id)->get();

    expect($avisos)->toHaveCount(1)
        ->and($avisos[0]->clave_evento)->toBe('trabajo_cerrado:12');
});

test('correr el caso de uso dos veces con el mismo evento deja las mismas filas: la segunda no crea nada', function () {
    $rol = ntfRol('administrador');
    $a = ntfCuenta([$rol]);
    $b = ntfCuenta([$rol]);
    $entregar = app(EntregarNotificacion::class);
    $evento = new TrabajoCerrado(9, 3, 7, 2, '12.5');

    expect($entregar->ejecutar($evento))->toBe(2)
        ->and($entregar->ejecutar($evento))->toBe(0)
        ->and($entregar->ejecutar($evento))->toBe(0)
        ->and(Notificacion::query()->count())->toBe(2)
        ->and(Notificacion::query()->deUsuario($a->id)->count())->toBe(1)
        ->and(Notificacion::query()->deUsuario($b->id)->count())->toBe(1);
});

test('hechos distintos sí generan avisos distintos para la misma cuenta', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);

    event(new TrabajoCerrado(1, 1, '1'));
    event(new TrabajoCerrado(2, 2, '1'));

    expect(Notificacion::query()->deUsuario($cuenta->id)->count())->toBe(2);
});

test('un reintento no resucita ni duplica un aviso que la cuenta ya dio de baja', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);
    $evento = new TrabajoCerrado(12, 12, '100');

    event($evento);
    Notificacion::query()->deUsuario($cuenta->id)->firstOrFail()->delete();

    event($evento);

    expect(Notificacion::query()->deUsuario($cuenta->id)->count())->toBe(0)
        ->and(Notificacion::withTrashed()->deUsuario($cuenta->id)->count())->toBe(1);
});

test('la base rechaza un aviso repetido para la misma cuenta y el mismo hecho, también si el original está dado de baja', function () {
    $cuenta = ntfCuenta();
    $original = ntfAviso($cuenta->id, 'trabajo_cerrado:1');

    expect(fn () => ntfAviso($cuenta->id, 'trabajo_cerrado:1'))->toThrow(UniqueConstraintViolationException::class);

    $original->delete();

    expect(fn () => ntfAviso($cuenta->id, 'trabajo_cerrado:1'))->toThrow(UniqueConstraintViolationException::class);
});

test('la misma clave de hecho para OTRA cuenta sí es un aviso distinto', function () {
    $uno = ntfCuenta();
    $otro = ntfCuenta();

    ntfAviso($uno->id, 'trabajo_cerrado:1');
    ntfAviso($otro->id, 'trabajo_cerrado:1');

    expect(Notificacion::query()->count())->toBe(2);
});

test('si dos procesos se cruzan y el otro gana la carrera, el reparto lo toma como «ya estaba» y no falla', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);
    $otroProceso = false;

    // Justo después de la búsqueda previa («¿ya existe?») y antes del INSERT, «el otro proceso» confirma
    // su fila. Va fuera de la transacción del reparto, como en una carrera real: si la escribiera adentro,
    // el SAVEPOINT la revertiría junto con el intento duplicado.
    DB::listen(function ($consulta) use (&$otroProceso, $cuenta): void {
        if ($otroProceso || ! str_starts_with($consulta->sql, 'select') || ! str_contains($consulta->sql, 'ntf_notificaciones')) {
            return;
        }

        $otroProceso = true;
        DB::table('ntf_notificaciones')->insert([
            'usuario_id' => $cuenta->id,
            'tipo' => 'trabajo_cerrado',
            'clave_evento' => 'trabajo_cerrado:12',
            'recurso_tipo' => 'trabajo',
            'recurso_id' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $creadas = app(EntregarNotificacion::class)->ejecutar(new TrabajoCerrado(12, 12, '100'));

    expect($otroProceso)->toBeTrue()
        ->and($creadas)->toBe(0)
        ->and(Notificacion::query()->deUsuario($cuenta->id)->count())->toBe(1);
});

// ── 2. Aislamiento entre cuentas ────────────────────────────────────────────

test('una cuenta ve solo sus avisos: la lectura de la campana nunca incluye los de otra', function () {
    $ana = ntfCuenta();
    $beto = ntfCuenta();
    ntfAviso($ana->id, 'trabajo_cerrado:1');
    ntfAviso($ana->id, 'trabajo_cerrado:2');
    ntfAviso($beto->id, 'trabajo_cerrado:3');

    $lectura = app(LecturaNotificaciones::class);

    expect($lectura->recientesDe($ana->id, 10))->toHaveCount(2)
        ->and($lectura->recientesDe($beto->id, 10))->toHaveCount(1)
        ->and($lectura->recientesDe(999, 10))->toBe([]);

    $idsDeAna = Notificacion::query()->deUsuario($ana->id)->pluck('id')->all();
    $idsMostradosABeto = array_map(static fn ($a) => $a->id, $lectura->recientesDe($beto->id, 10));

    expect(array_intersect($idsDeAna, $idsMostradosABeto))->toBe([]);
});

test('abrir el aviso de otra cuenta responde como si no existiera y no lo marca leído', function () {
    $ana = ntfCuenta();
    $beto = ntfCuenta();
    $deBeto = ntfAviso($beto->id, 'trabajo_cerrado:1');

    expect(fn () => app(AbrirNotificacion::class)->ejecutar($ana->id, $deBeto->id))->toThrow(ModelNotFoundException::class);
    // Y un id que no existe da exactamente lo mismo: no se distingue «es de otro» de «no existe».
    expect(fn () => app(AbrirNotificacion::class)->ejecutar($ana->id, 987654))->toThrow(ModelNotFoundException::class);

    expect($deBeto->fresh()->leida_en)->toBeNull();
});

test('abrir el aviso propio lo marca leído una sola vez y no pisa la hora de la primera lectura', function () {
    $ana = ntfCuenta();
    $aviso = ntfAviso($ana->id, 'trabajo_cerrado:1');

    $this->travelTo(now()->setTime(10, 0));
    app(AbrirNotificacion::class)->ejecutar($ana->id, $aviso->id);
    $primera = $aviso->fresh()->leida_en;

    $this->travelTo(now()->addHour());
    app(AbrirNotificacion::class)->ejecutar($ana->id, $aviso->id);

    expect($primera)->not->toBeNull()
        ->and($aviso->fresh()->leida_en->equalTo($primera))->toBeTrue();
});

test('abrir un aviso con la vista «como otro usuario» activa no lo marca leído ni falla: el destino sigue alcanzable', function () {
    $ana = ntfCuenta();
    $aviso = ntfAviso($ana->id, 'trabajo_cerrado:1');

    ModoSoloLectura::activar();

    try {
        $abierto = app(AbrirNotificacion::class)->ejecutar($ana->id, $aviso->id);
    } finally {
        ModoSoloLectura::desactivar();
    }

    expect($abierto->id)->toBe($aviso->id)
        ->and($aviso->fresh()->leida_en)->toBeNull();
});

test('marcar todas como leídas afecta solo a la cuenta que lo pide', function () {
    $ana = ntfCuenta();
    $beto = ntfCuenta();
    ntfAviso($ana->id, 'trabajo_cerrado:1');
    ntfAviso($ana->id, 'trabajo_cerrado:2');
    ntfAviso($beto->id, 'trabajo_cerrado:3');

    expect(app(MarcarTodasLeidas::class)->ejecutar($ana->id))->toBe(2)
        ->and(Notificacion::query()->deUsuario($ana->id)->sinLeer()->count())->toBe(0)
        ->and(Notificacion::query()->deUsuario($beto->id)->sinLeer()->count())->toBe(1)
        ->and(app(MarcarTodasLeidas::class)->ejecutar($ana->id))->toBe(0);
});

test('el controlador toma la cuenta de la sesión: el id de aviso de la petición no le da acceso a lo ajeno', function () {
    $ana = ntfCuenta();
    $beto = ntfCuenta();
    $deBeto = ntfAviso($beto->id, 'trabajo_cerrado:1');

    $peticion = Request::create("/panel/notificaciones/{$deBeto->id}/abrir");
    $peticion->setUserResolver(static fn (?string $guard = null) => $guard === 'interno' ? $ana : null);

    $controlador = app(NotificacionesController::class);
    $destino = new DestinoDeNotificacion(new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return true;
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
            return '/panel/dashboard';
        }
    });

    expect(fn () => $controlador->abrir($peticion, $deBeto->id, app(AbrirNotificacion::class), $destino))->toThrow(ModelNotFoundException::class);
});

// ── 3. Por rol asignado, no por rol activo ─────────────────────────────────

test('«por rol» alcanza a la cuenta que tiene el rol asignado aunque también tenga otros (operador y administrador)', function () {
    $operador = ntfRol('operador');
    $jefe = ntfRol('administrador');
    $abraham = ntfCuenta([$operador, $jefe]);
    $soloOperador = ntfCuenta([$operador]);

    $ids = app(LecturaUsuariosPorRol::class)->idsConRol('administrador');

    expect($ids)->toBe([$abraham->id])
        ->and(app(LecturaUsuariosPorRol::class)->idsConRol('operador'))->toBe([$abraham->id, $soloOperador->id]);

    // Y el aviso le llega: el rol activo de su sesión no interviene en el reparto.
    event(new TrabajoCerrado(9, 3, 7, 2, '12'));

    expect(Notificacion::query()->deUsuario($abraham->id)->count())->toBe(1)
        ->and(Notificacion::query()->deUsuario($soloOperador->id)->count())->toBe(0);
});

test('quedan fuera del reparto por rol: cuenta bloqueada, de app, dada de baja, con la asignación revocada o con el rol inactivo', function () {
    $rol = ntfRol('administrador');
    $vigente = ntfCuenta([$rol]);
    ntfCuenta([$rol], ['state' => false]);
    ntfCuenta([$rol], ['tipo_cuenta' => 'cliente']);
    ntfCuenta([$rol], ['deleted_at' => now()]);

    $revocada = ntfCuenta([$rol]);
    DB::table('sec_usuario_roles')->where('usuario_id', $revocada->id)->update(['deleted_at' => now()]);

    expect(app(LecturaUsuariosPorRol::class)->idsConRol('administrador'))->toBe([$vigente->id]);

    DB::table('sec_roles')->where('id', $rol)->update(['state' => false]);

    expect(app(LecturaUsuariosPorRol::class)->idsConRol('administrador'))->toBe([])
        ->and(app(LecturaUsuariosPorRol::class)->idsConRol('rol_que_no_existe'))->toBe([]);
});

// ── 4. Un fallo no rompe el negocio; el autor no se avisa a sí mismo ────────

test('un error al repartir se reporta pero nunca llega a quien anunció el hecho', function () {
    $this->esperaErroresReportados = true;

    $regla = new class implements ReglaNotificacion
    {
        public function evento(): string
        {
            return TrabajoCerrado::class;
        }

        public function armar(object $evento): NotificacionArmada
        {
            throw new RuntimeException('falla al armar el aviso');
        }
    };

    $listener = new EntregarNotificacionDelEvento(new EntregarNotificacion(
        new ReglasDeNotificacion([$regla]),
        app(ResolverDestinatarios::class),
        app(DispositivosPush::class),
        app(ArmarPush::class),
        app(PreferenciasDeAvisos::class),
        app(CorreoAlAdministrador::class),
    ));

    $listener->handle(new TrabajoCerrado(1, 1, '1'));

    Exceptions::assertReported(RuntimeException::class);
    expect(Notificacion::query()->count())->toBe(0);
});

test('quien dispara el hecho no se avisa a sí mismo, aunque tenga el rol', function () {
    $rol = ntfRol('administrador');
    $autor = ntfCuenta([$rol]);
    $colega = ntfCuenta([$rol]);

    Auth::guard('interno')->setUser($autor);
    Auth::shouldUse('interno');

    event(new TrabajoCerrado(12, 12, '100'));

    expect(Notificacion::query()->deUsuario($autor->id)->count())->toBe(0)
        ->and(Notificacion::query()->deUsuario($colega->id)->count())->toBe(1);
});

test('sin nadie autenticado (una consola, un job) no se excluye a nadie', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);

    event(new TrabajoCerrado(12, 12, '100'));

    expect(Notificacion::query()->deUsuario($cuenta->id)->count())->toBe(1);
});

test('el listener está registrado para cada evento que tiene regla, y para ninguno más', function () {
    $eventos = [
        TrabajoCerrado::class,
        // Marketplace (ADR 0036).
        EstadoDeAprobacionCambiado::class,
        AvisoDeCuenta::class,
        // Cuenta en espera y recordatorio de documentos (ADR 0066).
        AvisoDeSujeto::class,
        DocumentoPorVencer::class,
        DocumentoRechazado::class,
        DocumentoVencido::class,
        ProveedorRegistrado::class,
        // Negociación (ADR 0030, 0038 y 0041).
        AvisoDeNegociacion::class,
        // Calificaciones, reclamos y cierre del servicio (ADR 0031, 0033 y 0039).
        CalificacionRegistrada::class,
        CalificacionReportada::class,
        ReclamoAbierto::class,
        ReclamoResuelto::class,
        ReclamoApelado::class,
        ReclamoRespondido::class,
        ClienteAvisadoPorCalificacion::class,
        // Soporte (ADR 0057).
        TicketCreado::class,
        TicketRespondido::class,
        TicketConRespuesta::class,
        // Solicitudes de cambio de datos personales (ADR 0088).
        SolicitudDeCambioDeDatosResuelta::class,
        // Reportes del chat revisados.
        ReporteDelChatRevisado::class,
        // Lo que entra a revisión o a atención (ADR 0110).
        ClienteRegistrado::class,
        DocumentosDeSujetoActualizados::class,
        DronEnviadoARevision::class,
        CambioDeDatosSolicitado::class,
        ReclamoConRespuesta::class,
        ReporteDelChatAbierto::class,
        TicketReabierto::class,
        // Mensaje de un administrador (ADR 0116).
        MensajeDelAdministradorEnviado::class,
        // Aviso de operación.
        EliminacionDeCuentaFallida::class,
    ];

    foreach ($eventos as $evento) {
        expect(Event::hasListeners($evento))->toBeTrue("sin listener para {$evento}");
    }

    expect(app(ReglasDeNotificacion::class)->eventos())->toEqualCanonicalizing($eventos);
});

test('sin nadie a quien avisar el hecho no crea nada ni falla', function () {
    event(new TrabajoCerrado(12, 12, '100'));

    expect(Notificacion::query()->count())->toBe(0);
});

// ── Un destinatario roto no anula el aviso de los demás ────────────────────

// ── El aviso sale al confirmar, no antes ni si se revierte ──────────────────

test('dentro de una transacción el aviso NO sale hasta que se confirma', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);
    $vistoAdentro = null;

    DB::transaction(function () use ($cuenta, &$vistoAdentro): void {
        event(new TrabajoCerrado(12, 12, '100'));

        $vistoAdentro = Notificacion::query()->deUsuario($cuenta->id)->count();
    });

    expect($vistoAdentro)->toBe(0)
        ->and(Notificacion::query()->deUsuario($cuenta->id)->count())->toBe(1);
});

test('si la transacción se revierte, el hecho no se anuncia: ningún aviso de algo que no ocurrió', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);

    try {
        DB::transaction(function (): void {
            event(new TrabajoCerrado(12, 12, '100'));

            throw new RuntimeException('el alta falló después de anunciar');
        });
    } catch (RuntimeException) {
        // esperado
    }

    expect(Notificacion::query()->deUsuario($cuenta->id)->count())->toBe(0);
});

test('el aviso de una tanda anidada sale recién cuando confirma la transacción de afuera', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);
    $visto = [];

    DB::transaction(function () use ($cuenta, &$visto): void {
        DB::transaction(function (): void {
            event(new TrabajoCerrado(12, 12, '100'));
        });

        $visto[] = Notificacion::query()->deUsuario($cuenta->id)->count();
    });

    expect($visto)->toBe([0])
        ->and(Notificacion::query()->deUsuario($cuenta->id)->count())->toBe(1);
});

// ── La campana no tira el panel ─────────────────────────────────────────────

test('si falla la lectura de avisos, la cáscara del panel los reporta y sigue con la campana vacía', function () {
    $this->esperaErroresReportados = true;

    app()->instance(LecturaNotificaciones::class, new class implements LecturaNotificaciones
    {
        public function recientesDe(int $usuarioId, int $limite): array
        {
            throw new RuntimeException('no existe la tabla ntf_notificaciones');
        }
    });

    $cuenta = ntfCuenta([ntfRol('administrador')]);
    $metodo = new ReflectionMethod(CascaraPanel::class, 'notificaciones');

    $campana = $metodo->invoke(app(CascaraPanel::class), $cuenta, 1);

    Exceptions::assertReported(RuntimeException::class);
    expect($campana)->toBe([]);
});

test('la cáscara arma la campana con enlace, id y el texto ya traducido', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);
    $aviso = ntfAviso($cuenta->id, 'trabajo_cerrado:1', ['parametros' => ['solicitud' => '12', 'hectareas' => '10,00']]);

    $campana = (new ReflectionMethod(CascaraPanel::class, 'notificaciones'))->invoke(app(CascaraPanel::class), $cuenta, 1);

    expect($campana)->toHaveCount(1)
        ->and($campana[0])->toMatchArray([
            'id' => $aviso->id,
            'icon' => 'task_alt',
            'title' => 'Se cerró un trabajo de 10,00 ha (solicitud #12).',
            'unread' => true,
            'href' => route('panel.notificaciones.abrir', $aviso->id),
        ]);
});

// ── 5. Soft delete y bitácora ───────────────────────────────────────────────

test('el borrado físico de un aviso está bloqueado (invariante 8)', function () {
    $aviso = ntfAviso(ntfCuenta()->id, 'trabajo_cerrado:1');

    expect(fn () => $aviso->forceDelete())->toThrow(BorradoFisicoNoPermitido::class);
});

test('repartir un aviso y abrirlo dejan huella en la bitácora, sin que ningún caso de uso la llame (invariante 9)', function () {
    $cuenta = ntfCuenta([ntfRol('administrador')]);

    event(new TrabajoCerrado(12, 12, '100'));
    $aviso = Notificacion::query()->deUsuario($cuenta->id)->firstOrFail();

    expect(Bitacora::query()->where('tabla', 'ntf_notificaciones')->where('registro_id', $aviso->id)->where('accion', 'creado')->count())->toBe(1);

    app(AbrirNotificacion::class)->ejecutar($cuenta->id, $aviso->id);

    expect(Bitacora::query()->where('tabla', 'ntf_notificaciones')->where('registro_id', $aviso->id)->where('accion', 'actualizado')->count())->toBe(1);
});

test('marcar todas como leídas deja una fila de bitácora por aviso, no un UPDATE masivo que se la salte', function () {
    $cuenta = ntfCuenta();
    ntfAviso($cuenta->id, 'trabajo_cerrado:1');
    ntfAviso($cuenta->id, 'trabajo_cerrado:2');

    app(MarcarTodasLeidas::class)->ejecutar($cuenta->id);

    expect(Bitacora::query()->where('tabla', 'ntf_notificaciones')->where('accion', 'actualizado')->count())->toBe(2);
});

test('la autoría queda en la fila: quién disparó el hecho es created_by', function () {
    $autor = ntfCuenta();
    $destinatario = ntfCuenta([ntfRol('administrador')]);
    Auth::guard('interno')->setUser($autor);
    Auth::shouldUse('interno');

    event(new TrabajoCerrado(12, 12, '100'));

    expect(Notificacion::query()->deUsuario($destinatario->id)->firstOrFail()->created_by)->toBe($autor->id);
});

// ── La lectura de la campana ────────────────────────────────────────────────

test('la lectura prioriza los no leídos: uno viejo sin leer no queda afuera por culpa de leídos más nuevos', function () {
    $cuenta = ntfCuenta();
    $this->travelTo(now()->subDays(3));
    ntfAviso($cuenta->id, 'trabajo_cerrado:1');            // el viejo, sin leer
    $this->travelTo(now()->addDays(3));

    foreach (range(2, 6) as $n) {
        ntfAviso($cuenta->id, "trabajo_cerrado:{$n}", ['leida_en' => now()]);   // cinco leídos nuevos
    }

    $lectura = app(LecturaNotificaciones::class)->recientesDe($cuenta->id, 3);

    expect($lectura)->toHaveCount(3)
        ->and(collect($lectura)->where('leida', false))->toHaveCount(1);
});

test('la lectura respeta el tope, va del más nuevo al más viejo y devuelve el texto ya traducido y el ícono', function () {
    $cuenta = ntfCuenta();
    $this->travelTo(now()->subHours(2));
    ntfAviso($cuenta->id, 'trabajo_cerrado:1', ['parametros' => ['solicitud' => '5', 'hectareas' => '1,00']]);
    $this->travelTo(now()->addHours(2));
    ntfAviso($cuenta->id, 'trabajo_cerrado:2', ['parametros' => ['solicitud' => '6', 'hectareas' => '2,00']]);

    $lectura = app(LecturaNotificaciones::class)->recientesDe($cuenta->id, 10);

    expect($lectura[0]->titulo)->toBe('Se cerró un trabajo de 2,00 ha (solicitud #6).')
        ->and($lectura[1]->titulo)->toBe('Se cerró un trabajo de 1,00 ha (solicitud #5).')
        ->and($lectura[0]->icono)->toBe('task_alt')
        ->and(app(LecturaNotificaciones::class)->recientesDe($cuenta->id, 1))->toHaveCount(1)
        ->and(app(LecturaNotificaciones::class)->recientesDe($cuenta->id, 0))->toBe([]);
});

// ── A dónde lleva el click, según el rol activo ─────────────────────────────

/** @return AutorizacionPanelWeb un doble que concede solo los permisos dados */
function ntfAutorizacion(array $permisos): AutorizacionPanelWeb
{
    return new class($permisos) implements AutorizacionPanelWeb
    {
        /** @param list<string> $permisos */
        public function __construct(private array $permisos) {}

        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, $this->permisos, true);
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
            return 'http://localhost/panel/dashboard';
        }
    };
}

test('el click lleva al recurso si el rol activo puede verlo y, si no, a su primera pantalla — nunca a un 403', function (RecursoNotificable $recurso, string $permiso, string $rutaEsperada) {
    $aviso = new Notificacion(['recurso_tipo' => $recurso, 'recurso_id' => 42]);
    $peticion = Request::create('/panel/notificaciones/1/abrir');

    $conPermiso = (new DestinoDeNotificacion(ntfAutorizacion([$permiso])))->url($peticion, $aviso);
    $sinPermiso = (new DestinoDeNotificacion(ntfAutorizacion([])))->url($peticion, $aviso);

    expect($conPermiso)->toBe(route($rutaEsperada, 42))
        ->and($sinPermiso)->toBe('http://localhost/panel/dashboard');
})->with([
    'cliente' => [RecursoNotificable::Cliente, 'solicitudes.cliente.ver', 'panel.cuentas.clientes.show'],
    'solicitud' => [RecursoNotificable::Solicitud, 'solicitudes.solicitud.ver', 'panel.solicitudes.show'],
    'proveedor' => [RecursoNotificable::Proveedor, 'proveedores.proveedor.ver', 'panel.cuentas.proveedores.show'],
]);

test('cada recurso que un aviso puede nombrar tiene destino: el match del destino cubre todos los casos', function () {
    $peticion = Request::create('/x');

    foreach (RecursoNotificable::cases() as $recurso) {
        $url = (new DestinoDeNotificacion(ntfAutorizacion([])))->url($peticion, new Notificacion(['recurso_tipo' => $recurso, 'recurso_id' => 1]));

        expect($url)->toBeString();
    }
});

// ── Rutas ───────────────────────────────────────────────────────────────────

test('las rutas de la campana exigen sesión interna y rol activo, y el id del aviso es numérico y cabe en un entero', function () {
    $abrir = Route::getRoutes()->getByName('panel.notificaciones.abrir');
    $marcar = Route::getRoutes()->getByName('panel.notificaciones.marcar-todas');

    expect($abrir)->not->toBeNull()
        ->and($marcar)->not->toBeNull()
        ->and($abrir->methods())->toContain('GET')
        ->and($marcar->methods())->toContain('POST')
        ->and($marcar->methods())->not->toContain('GET')
        ->and($abrir->gatherMiddleware())->toContain('auth:interno')->toContain('rol.activo')
        ->and($marcar->gatherMiddleware())->toContain('auth:interno')->toContain('rol.activo')
        ->and($abrir->wheres)->toHaveKey('notificacion', '[0-9]{1,18}');
});

// ── 6. La garantía es de código, no de un test de endpoint ──────────────────

/** @return list<string> rutas relativas de los archivos PHP de app/ */
function ntfArchivosDeApp(): array
{
    $raiz = dirname(__DIR__, 2);
    $archivos = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz.'/app', FilesystemIterator::SKIP_DOTS)) as $archivo) {
        if ($archivo->isFile() && $archivo->getExtension() === 'php') {
            $archivos[] = substr($archivo->getPathname(), strlen($raiz) + 1);
        }
    }

    sort($archivos);

    return $archivos;
}

test('todo acceso al modelo Notificacion sale acotado por cuenta con deUsuario()', function () {
    $raiz = dirname(__DIR__, 2);
    $sinAcotar = [];

    foreach (ntfArchivosDeApp() as $ruta) {
        $codigo = (string) file_get_contents($raiz.'/'.$ruta);

        // El modelo, y la pantalla de avisos del panel (`notificaciones.aviso.ver`): ve los de
        // todas las cuentas a propósito, como auditoría del sistema, y solo con ese permiso.
        if (in_array($ruta, [
            'app/Dominios/Notificaciones/Infraestructura/Eloquent/Notificacion.php',
            'app/Dominios/Notificaciones/Infraestructura/Http/Controllers/Web/AvisosController.php',
            // Retira a propósito, de todas las cuentas, el aviso «nueva solicitud abierta» de una solicitud que ya no se puede ofertar.
            'app/Dominios/Notificaciones/Aplicacion/RetirarAvisosDeSolicitud.php',
            // Redacta el nombre de una cuenta eliminada en los avisos de otros: por recurso e id, sin leerlos para nadie.
            'app/Dominios/Notificaciones/Aplicacion/RedactarAvisos.php',
        ], true)) {
            continue;
        }

        // Cada consulta que arranca en `Notificacion::` (query, withTrashed, where, find…) tiene
        // que llamar a `deUsuario(` antes de terminar la sentencia. `create` no lee: solo escribe.
        preg_match_all('/(?<![A-Za-z_])Notificacion::(?!create\b|creating\b|class\b)\w+\([^;]*;/s', $codigo, $consultas);

        foreach ($consultas[0] as $consulta) {
            if (! str_contains($consulta, 'deUsuario(')) {
                $sinAcotar[] = $ruta.': '.preg_replace('/\s+/', ' ', mb_substr($consulta, 0, 90));
            }
        }
    }

    expect($sinAcotar)->toBe([], "Una consulta a Notificacion sin ->deUsuario(): el aviso de otra cuenta quedaría al alcance.\n".implode("\n", $sinAcotar));
});

test('ningún archivo fuera del módulo Notificaciones usa el modelo Notificacion', function () {
    $raiz = dirname(__DIR__, 2);
    $intrusos = [];

    foreach (ntfArchivosDeApp() as $ruta) {
        if (str_starts_with($ruta, 'app/Dominios/Notificaciones/')) {
            continue;
        }

        if (str_contains((string) file_get_contents($raiz.'/'.$ruta), 'Infraestructura\Eloquent\Notificacion')) {
            $intrusos[] = $ruta;
        }
    }

    expect($intrusos)->toBe([]);
});

test('el módulo Notificaciones no escribe en tablas ajenas: solo ntf_notificaciones', function () {
    $raiz = dirname(__DIR__, 2);
    $ajenas = [];

    foreach (ntfArchivosDeApp() as $ruta) {
        if (! str_starts_with($ruta, 'app/Dominios/Notificaciones/')) {
            continue;
        }

        $codigo = (string) file_get_contents($raiz.'/'.$ruta);

        if (preg_match('/DB::table\(|->from\(|\'(?!ntf_)(?:sec|com|ope|per|fin|inv|man|mez|cpn|dis|syn|plt)_[a-z_]+\'/', $codigo) === 1) {
            $ajenas[] = $ruta;
        }
    }

    expect($ajenas)->toBe([]);
});

test('cada evento de la primera cadena lo anuncia un solo archivo, el del módulo dueño de esa transición', function () {
    $raiz = dirname(__DIR__, 2);
    $emisores = [
        'TrabajoCerrado' => 'app/Dominios/Operaciones/Aplicacion/MaquinaEstados/MaquinaEstadosTrabajo.php',
    ];

    foreach ($emisores as $evento => $esperado) {
        $encontrados = array_values(array_filter(
            ntfArchivosDeApp(),
            static fn (string $ruta): bool => str_contains((string) file_get_contents($raiz.'/'.$ruta), "event(new {$evento}("),
        ));

        expect($encontrados)->toBe([$esperado], "«{$evento}» debe anunciarlo solo {$esperado}");
    }
});

test('el trabajo cerrado se anuncia DESPUÉS de persistir la transición', function () {
    $raiz = dirname(__DIR__, 2);

    // Posición de cada marca; `false` (la marca desapareció) tiene que hacer fallar la prueba, no pasar.
    $despues = function (string $archivo, string $evento, string $marca) use ($raiz): void {
        $codigo = (string) file_get_contents($raiz.'/'.$archivo);
        $anuncio = strpos($codigo, $evento);
        $previa = strpos($codigo, $marca);

        expect($anuncio)->not->toBeFalse("{$archivo} ya no anuncia {$evento}")
            ->and($previa)->not->toBeFalse("{$archivo} ya no contiene «{$marca}»")
            ->and($anuncio)->toBeGreaterThan($previa, "{$archivo}: {$evento} tiene que ir después de «{$marca}»");
    };

    $despues('app/Dominios/Operaciones/Aplicacion/MaquinaEstados/MaquinaEstadosTrabajo.php', 'event(new TrabajoCerrado(', '$trabajo->save();');
});
