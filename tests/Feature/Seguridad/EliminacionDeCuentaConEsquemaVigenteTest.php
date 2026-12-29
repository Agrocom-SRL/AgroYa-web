<?php

use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Indicadores\Dominio\AccionRechazada;
use App\Dominios\Negociacion\Aplicacion\EliminacionDeNegociaciones;
use App\Dominios\Proveedores\Aplicacion\RegistrarOperador;
use App\Dominios\Reclamos\Aplicacion\EliminacionDeReclamos;
use App\Dominios\Seguridad\Aplicacion\EliminarMiCuenta;
use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use App\Dominios\Solicitudes\Aplicacion\DarDeBajaTodosMisTrabajos;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\SesionDeApp;

/*
 * La eliminación de extremo a extremo con TODAS las migraciones y los participantes reales: una columna retirada o una tabla
 * renombrada que el código siga usando falla acá.
 */

final class CorreoDeEliminacionVigente implements EnviadorDeCodigo
{
    public static string $codigo = '';

    public function disponible(CanalDeCodigo $canal): bool
    {
        return true;
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        self::$codigo = $codigo;
    }
}

/** Falla solo para una cuenta. */
final class ParticipanteQueFalla implements ParticipanteDeEliminacion
{
    public static int $usuarioId = 0;

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        if ($usuarioId === self::$usuarioId) {
            throw new RuntimeException('fallo de prueba');
        }
    }
}

beforeEach(function () {
    Storage::fake();
    config(['verificacion.celular.activo' => false, 'verificacion.modo_desarrollo' => false, 'verificacion.codigo.intervalo_reenvio_segundos' => 0]);
    app()->instance(EnviadorDeCodigo::class, new CorreoDeEliminacionVigente);
    $this->artisan('migrate')->assertSuccessful();
    $this->seed(SeguridadSeeder::class);
    // Sin un administrador que los reciba no se crean los avisos que nombran a quien se registra.
    $admin = filaDeEliminacion('sec_usuarios', ['name' => 'Admin', 'username' => 'admin.prueba', 'password' => 'x', 'state' => true, 'type' => 'interno', 'tipo_cuenta' => 'panel']);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $admin, 'rol_id' => DB::table('sec_roles')->where('name', 'administrador')->value('id')]);
});

/** Inserta una fila llenando solo lo obligatorio que no se indique. */
function filaDeEliminacion(string $tabla, array $datos): int
{
    foreach (Schema::getColumns($tabla) as $columna) {
        if ($columna['nullable'] || $columna['default'] !== null || $columna['auto_increment'] || array_key_exists($columna['name'], $datos)) {
            continue;
        }

        $datos[$columna['name']] = match (true) {
            str_contains($columna['type_name'], 'int'), str_contains($columna['type_name'], 'numeric') => 1,
            str_contains($columna['type_name'], 'date'), str_contains($columna['type_name'], 'time') => now(),
            str_contains($columna['name'], 'uuid') => (string) Str::uuid(),
            default => 'x',
        };
    }

    return (int) DB::table($tabla)->insertGetId($datos);
}

/** Una cuenta con datos en lo que cada módulo anonimiza. */
function cuentaConDatos(string $tipo): SecUser
{
    Schema::disableForeignKeyConstraints();
    $datos = ['email' => "{$tipo}@correo.test", 'nombre' => 'Zulema Quiroga', 'username' => "zulema.{$tipo}", 'password' => 'abcd', 'telefono' => '+59170012345', 'documento_identidad' => '9988776'];
    $ficha = $tipo === 'cliente' ? Autorregistro::cliente($datos) : Autorregistro::proveedor($datos);
    $usuario = SecUser::query()->where('username', "zulema.{$tipo}")->firstOrFail();
    $id = $usuario->id;

    if ($usuario->persona_id === null) {
        $persona = filaDeEliminacion('sec_personas', ['documento_numero' => '9988776', 'nombres' => 'Zulema', 'apellidos' => 'Quiroga']);
        DB::table('sec_usuarios')->where('id', $id)->update(['persona_id' => $persona]);
    }

    if ($tipo === 'cliente') {
        $terreno = filaDeEliminacion('sol_terrenos', ['cliente_id' => $ficha->id]);
        filaDeEliminacion('sol_terreno_fotos', ['terreno_id' => $terreno, 'archivo' => 'a.jpg']);
        $solicitud = filaDeEliminacion('sol_solicitudes_servicio', ['cliente_id' => $ficha->id, 'terreno_id' => $terreno, 'estado' => 'finalizada']);
    } else {
        $dron = filaDeEliminacion('flo_drones', ['dueno_proveedor_id' => $ficha->id]);
        filaDeEliminacion('flo_dron_fotos', ['dron_id' => $dron, 'archivo' => 'b.jpg']);
        filaDeEliminacion('ver_documentos', ['sujeto_tipo' => 'dron', 'sujeto_id' => $dron, 'archivo_ref' => 'c.jpg']);
        $solicitud = filaDeEliminacion('sol_solicitudes_servicio', ['cliente_id' => filaDeEliminacion('sol_clientes', ['usuario_id' => 999]), 'estado' => 'finalizada']);
        filaDeEliminacion('neg_ofertas', ['proveedor_id' => $ficha->id, 'solicitud_id' => $solicitud, 'estado' => 'aceptada']);
    }

    filaDeEliminacion('neg_mensajes', ['autor_usuario_id' => $id, 'solicitud_id' => $solicitud, 'tipo' => 'texto', 'texto' => 'Zulema escribe']);
    filaDeEliminacion('neg_mensajes', ['autor_usuario_id' => $id, 'solicitud_id' => $solicitud, 'tipo' => 'foto', 'archivo' => 'd.jpg']);
    filaDeEliminacion('sol_solicitud_avances', ['solicitud_id' => $solicitud, 'archivo' => 'e.jpg', 'autor_usuario_id' => $id]);
    $ticket = filaDeEliminacion('sop_tickets', ['usuario_id' => $id, 'asunto' => 'Zulema', 'detalle' => 'Zulema']);
    $mensaje = filaDeEliminacion('sop_mensajes', ['ticket_id' => $ticket, 'autor_usuario_id' => $id, 'texto' => 'Zulema']);
    filaDeEliminacion('sop_adjuntos', ['ticket_id' => $ticket, 'mensaje_id' => $mensaje, 'archivo' => 'f.jpg']);
    $reclamo = filaDeEliminacion('rcl_reclamos', ['abierta_por_usuario_id' => $id, 'solicitud_id' => $solicitud, 'estado' => 'resuelta', 'detalle' => 'Zulema']);
    filaDeEliminacion('rcl_mensajes', ['reclamo_id' => $reclamo, 'autor_usuario_id' => $id, 'texto' => 'Zulema']);
    filaDeEliminacion('cal_calificaciones', ['autor_usuario_id' => $id, 'solicitud_id' => $solicitud, 'comentario' => 'Zulema']);
    filaDeEliminacion('cal_penalizaciones', ['autor_usuario_id' => $id, 'cuenta_usuario_id' => $id, 'solicitud_id' => $solicitud, 'motivo' => 'Zulema']);
    filaDeEliminacion('ntf_notificaciones', ['usuario_id' => $id]);
    filaDeEliminacion('sec_contactos_referencia', ['usuario_id' => $id, 'nombre' => 'Zulema']);
    Schema::enableForeignKeyConstraints();

    return $usuario;
}

function pedirEliminacionVigente(SecUser $usuario): void
{
    $rol = DB::table('sec_usuario_roles')->where('usuario_id', $usuario->id)->value('rol_id');
    $token = SesionDeApp::token($usuario, idRol: $rol === null ? null : (int) $rol);
    comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'correo'])->assertStatus(202);
    comoDispositivo($token)->postJson('/api/cuenta/eliminacion', ['codigo' => CorreoDeEliminacionVigente::$codigo])->assertStatus(202);
}

it('elimina de extremo a extremo y no deja datos personales', function (string $tipo) {
    $usuario = cuentaConDatos($tipo);
    pedirEliminacionVigente($usuario);
    $this->travel(8)->days();

    $this->artisan('cuentas:ejecutar-eliminaciones')->assertSuccessful();

    expect(DB::table('sec_eliminaciones')->value('estado'))->toBe('ejecutada');

    $restos = [];

    foreach (Schema::getTableListing(schemaQualified: false) as $tabla) {
        foreach (DB::table($tabla)->get() as $registro) {
            foreach ((array) $registro as $columna => $valor) {
                if (is_string($valor) && preg_match('/zulema|quiroga|9988776|70012345|@correo\.test/i', $valor) === 1) {
                    $restos[] = "{$tabla}.{$columna}";
                }
            }
        }
    }

    expect(array_values(array_unique($restos)))->toBe([]);
})->with(['cliente', 'proveedor']);

it('si una cuenta falla, las demás se ejecutan, se avisa al administrador y se reintenta', function () {
    $primera = cuentaConDatos('cliente');
    pedirEliminacionVigente($primera);
    $segunda = Autorregistro::cliente(['email' => 'otra@correo.test', 'nombre' => 'Otra Persona', 'username' => 'otra', 'password' => 'abcd', 'telefono' => '+59170099999']);
    pedirEliminacionVigente(SecUser::query()->where('username', 'otra')->firstOrFail());
    $this->travel(8)->days();

    ParticipanteQueFalla::$usuarioId = $primera->id;
    app()->tag(ParticipanteQueFalla::class, 'eliminacion.participantes');
    app()->forgetInstance(EliminarMiCuenta::class);

    $this->artisan('cuentas:ejecutar-eliminaciones')->assertFailed();

    expect(DB::table('sec_eliminaciones')->orderBy('id')->pluck('estado')->all())->toBe(['solicitada', 'ejecutada'])
        ->and(DB::table('sec_usuarios')->where('id', $primera->id)->value('username'))->toBe('zulema.cliente');
    $this->artisan('cuentas:eliminaciones-atrasadas')->expectsOutputToContain('vencidas sin ejecutar: 1')->assertSuccessful();

    ParticipanteQueFalla::$usuarioId = 0;
    $this->artisan('cuentas:ejecutar-eliminaciones')->assertSuccessful();

    expect(DB::table('sec_eliminaciones')->where('estado', 'ejecutada')->count())->toBe(2);
});

it('el código no nombra columnas que las migraciones retiraron de todas las tablas', function () {
    $retiradas = [];

    foreach (glob(database_path('migrations/*.php')) ?: [] as $archivo) {
        $subida = preg_split('/function down\s*\(/', (string) file_get_contents($archivo))[0];
        preg_match_all('/dropColumn\(([^;]*)\);/s', $subida, $llamadas);
        preg_match_all("/'(\w+)'/", implode(' ', $llamadas[1]), $nombres);
        $retiradas = [...$retiradas, ...$nombres[1]];
    }

    // Una columna que sigue viva en otra tabla (`numero_serie`, `tipo`) no se puede vigilar por nombre.
    $vigentes = array_merge(...array_map(
        static fn (string $tabla): array => Schema::getColumnListing($tabla),
        Schema::getTableListing(schemaQualified: false),
    ));
    $retiradas = array_diff(array_unique($retiradas), $vigentes);

    expect($retiradas)->toContain('fecha_nacimiento');

    $usos = [];

    foreach (File::allFiles(app_path()) as $archivo) {
        // La bitácora guarda valores de columnas que ya no existen y hay que seguir redactándolos.
        if ($archivo->getFilename() === 'RedactarBitacora.php') {
            continue;
        }

        foreach ($retiradas as $columna) {
            if (preg_match("/(['\"]){$columna}\\1|->{$columna}\b/", $archivo->getContents()) === 1) {
                $usos[] = "{$archivo->getRelativePathname()}: {$columna}";
            }
        }
    }

    expect($usos)->toBe([]);
});

/** Registro real por celular: token de verificación ya confirmado y el endpoint de la app. */
function registrarYVerificarPorCelular(string $app, string $correo = 'zulema@correo.test'): SecUser
{
    pedirRegistroPorCelular($app, $correo)->assertStatus(201);

    return SecUser::query()->where('email', $correo)->where('tipo_cuenta', $app)->firstOrFail();
}

function pedirRegistroPorCelular(string $app, string $correo = 'zulema@correo.test'): TestResponse
{
    config(['verificacion.celular.activo' => true]);
    $token = Str::random(40);
    SecVerificacionDeTelefono::query()->create([
        'uuid' => (string) Str::uuid(), 'correo' => $correo, 'app' => $app, 'canal' => 'correo', 'intentos' => 0,
        'codigo_hash' => str_repeat('a', 64), 'vence_en' => now()->addMinutes(10), 'verificada_en' => now(),
        'token_hash' => TokensDeVerificacionDeTelefono::hash($token), 'token_vence_en' => now()->addMinutes(30),
    ]);
    app('auth')->forgetGuards();

    return test()->postJson($app === 'cliente' ? '/api/clientes/registro-por-celular' : '/api/proveedores/registro-por-celular', [
        'token_de_verificacion' => $token, 'telefono' => '+59170012345', 'nombre' => 'Zulema', 'apellido' => 'Quiroga',
        'documento_identidad' => ['numero' => '9988776'], 'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
    ]);
}

/** @return list<string> columnas donde sigue apareciendo algún dato de la persona */
function restosPersonales(): array
{
    // Excepciones declaradas en la política de eliminación, «Qué se conserva».
    $declaradas = [
        // Nota libre de la oferta: queda en el historial de la negociación.
        'neg_ofertas.nota',
        // Ticket enviado desde la web pública: se borra a los 12 meses de cerrarse.
        'sop_tickets.contacto_nombre', 'sop_tickets.contacto_correo', 'sop_tickets.contacto_celular',
    ];
    $restos = [];

    foreach (Schema::getTableListing(schemaQualified: false) as $tabla) {
        foreach (DB::table($tabla)->get() as $registro) {
            foreach ((array) $registro as $columna => $valor) {
                if (is_string($valor) && preg_match('/zulema|quiroga|9988776|70012345|@correo\.test/iu', $valor) === 1) {
                    $restos["{$tabla}.{$columna}"] = true;
                }
            }
        }
    }

    return array_values(array_diff(array_keys($restos), $declaradas));
}

function eliminarYVencer(SecUser ...$cuentas): void
{
    foreach ($cuentas as $cuenta) {
        pedirEliminacionVigente($cuenta);
    }

    test()->travel(8)->days();
    test()->artisan('cuentas:ejecutar-eliminaciones')->assertSuccessful();
    test()->artisan('cuentas:limpiar-verificaciones-telefono')->assertSuccessful();
}

it('tras el registro real y la eliminación no queda ningún dato en ninguna tabla', function (string $app) {
    $cuenta = registrarYVerificarPorCelular($app);
    expect(restosPersonales())->toContain('ntf_notificaciones.parametros');

    eliminarYVencer($cuenta);

    expect(restosPersonales())->toBe([]);
})->with(['cliente', 'proveedor']);

it('con cuenta en las dos apps, la eliminada puede volver a registrarse y nunca hay dos vivas del mismo tipo', function (string $app) {
    $cliente = registrarYVerificarPorCelular('cliente');
    $proveedor = registrarYVerificarPorCelular('proveedor', 'zulema.op@correo.test');
    $persona = $cliente->persona_id;
    expect($proveedor->persona_id)->toBe($persona);

    eliminarYVencer($app === 'cliente' ? $cliente : $proveedor);
    $correo = 'vuelve@correo.test';
    $nueva = registrarYVerificarPorCelular($app, $correo);

    expect($nueva->persona_id)->toBe($persona)
        ->and(DB::table('sec_personas')->where('id', $persona)->value('nombres'))->toBe('Zulema')
        ->and(DB::table('sec_usuarios')->where('persona_id', $persona)->count())->toBe(2);
    expect(fn () => DB::table('sec_usuarios')->where('id', $app === 'cliente' ? $cliente->id : $proveedor->id)->update(['persona_id' => $persona]))
        ->toThrow(QueryException::class);
})->with(['cliente', 'proveedor']);

it('la migración limpia lo que dejaron las eliminaciones ya ejecutadas y se puede repetir', function () {
    $cuenta = registrarYVerificarPorCelular('proveedor');
    eliminarYVencer($cuenta);
    DB::table('prv_proveedores')->where('usuario_titular_id', $cuenta->id)->update(['nombres' => 'Zulema', 'apellidos' => 'Quiroga', 'documento_identidad' => '9988776']);
    DB::table('ntf_notificaciones')->where('tipo', 'proveedor_registrado')->update(['parametros' => json_encode(['tipo' => 'independiente', 'nombre' => 'Zulema Quiroga'])]);
    DB::table('sec_verificaciones_telefono')->update(['correo' => 'zulema@correo.test', 'deleted_at' => now()]);

    $migracion = require database_path('migrations/2027_02_24_110100_borra_datos_personales_de_cuentas_eliminadas.php');
    $migracion->up();
    $migracion->up();

    expect(restosPersonales())->toBe([]);
});

it('al eliminar a un integrante de un tercero solo se redactan los avisos de sus ofertas', function (string $quien) {
    $titular = registrarYVerificarPorCelular('proveedor');
    $proveedor = (int) DB::table('prv_proveedores')->where('usuario_titular_id', $titular->id)->value('id');
    DB::table('prv_proveedores')->where('id', $proveedor)->update(['tipo' => 'tercero']);
    Schema::disableForeignKeyConstraints();
    $integrante = filaDeEliminacion('sec_usuarios', ['name' => 'Matilde Rocha', 'username' => 'matilde', 'state' => true, 'type' => 'interno', 'tipo_cuenta' => 'proveedor']);
    $operador = filaDeEliminacion('prv_operadores', ['proveedor_id' => $proveedor, 'usuario_id' => $integrante]);
    $admin = (int) DB::table('sec_usuarios')->where('username', 'admin.prueba')->value('id');
    $operadorTitular = (int) DB::table('prv_operadores')->where('usuario_id', $titular->id)->value('id');
    $avisos = [];
    $cliente = filaDeEliminacion('sol_clientes', ['usuario_id' => 999]);

    foreach (['integrante' => $operador, 'titular' => $operadorTitular] as $de => $operadorId) {
        $equipo = filaDeEliminacion('flo_equipos', ['proveedor_id' => $proveedor, 'operador_id' => $operadorId, 'dron_id' => filaDeEliminacion('flo_drones', ['dueno_proveedor_id' => $proveedor, 'origen' => 'externo'])]);
        $solicitud = filaDeEliminacion('sol_solicitudes_servicio', ['cliente_id' => $cliente, 'estado' => 'finalizada']);
        $oferta = filaDeEliminacion('neg_ofertas', ['proveedor_id' => $proveedor, 'solicitud_id' => $solicitud, 'equipo_id' => $equipo, 'estado' => 'aceptada']);

        foreach (['oferta_recibida' => $oferta, 'solicitud_adjudicada' => $solicitud, 'calificacion_reportada' => $solicitud] as $tipo => $id) {
            $avisos[$de][] = filaDeEliminacion('ntf_notificaciones', ['usuario_id' => $admin, 'tipo' => $tipo, 'clave_evento' => "{$tipo}:{$id}", 'parametros' => json_encode(['proveedor' => $de]), 'recurso_tipo' => 'solicitud', 'recurso_id' => $solicitud]);
        }
    }
    Schema::enableForeignKeyConstraints();

    DB::table('sec_eliminaciones')->insert(['usuario_id' => $integrante, 'tipo_cuenta' => 'proveedor', 'origen' => 'app', 'estado' => $quien === 'tarea' ? 'solicitada' : 'ejecutada', 'solicitada_en' => now()->subDays(9), 'ejecutar_desde' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);

    if ($quien === 'tarea') {
        $this->artisan('cuentas:ejecutar-eliminaciones')->assertSuccessful();
    } else {
        (require database_path('migrations/2027_02_24_110100_borra_datos_personales_de_cuentas_eliminadas.php'))->up();
    }

    $nombres = static fn (array $ids): array => DB::table('ntf_notificaciones')->whereIn('id', $ids)->pluck('parametros')
        ->map(static fn (string $p): string => json_decode($p, true)['proveedor'])->unique()->values()->all();

    expect($nombres($avisos['integrante']))->toBe(['Cuenta eliminada'])
        ->and($nombres($avisos['titular']))->toBe(['titular']);
})->with(['tarea', 'migracion']);

it('dos registros a la vez con el mismo documento responden como cuenta ya registrada, sin tapar otros errores', function (string $choque, int $estado) {
    SecPersona::creating(function () use ($choque): void {
        // Lo que ve el que pierde la carrera: el índice rechaza y la persona del otro todavía no le aparece.
        throw new QueryException('sqlite', 'insert into sec_personas', [], new PDOException("UNIQUE constraint failed: {$choque}"));
    });

    $respuesta = pedirRegistroPorCelular('cliente');

    expect($respuesta->getStatusCode())->toBe($estado);
    $estado === 409 && $respuesta->assertJsonPath('codigo', 'cuenta_ya_registrada');
})->with([
    'índice del documento' => ['sec_personas.documento_tipo_activo, sec_personas.documento_numero_activo', 409],
    'otro índice' => ['sec_personas.otro', 500],
]);

it('«Eliminar» del panel no deja datos, tampoco en vetos ni mensajes; si falla a medias, la cuenta queda como estaba', function () {
    $usuario = cuentaConDatos('cliente');
    DB::table('sop_tickets')->update(['estado' => 'cerrado']);
    DB::table('sec_personas')->where('documento_numero', '9988776')->update(['documento_tipo' => 'ci']);
    DB::table('sec_usuarios')->where('id', $usuario->id)->update(['created_at' => now()->subDays(400), 'ultima_actividad_en' => now()->subDays(390)]);
    $admin = (int) DB::table('sec_usuarios')->where('username', 'admin.prueba')->value('id');
    $sujeto = new SujetoDelIndicador($usuario->id, 'cliente', (int) DB::table('sol_clientes')->where('usuario_id', $usuario->id)->value('id'));
    $acciones = app(AccionesSobreCuenta::class);
    $acciones->escribir($sujeto, 'Zulema, responde por favor', (string) Str::uuid(), $admin);
    app(VetosDeCuentas::class)->vetar($usuario->id, 'Zulema Quiroga estafó', $admin);
    app(VetosDeCuentas::class)->quitar($usuario->id, 'Zulema aclaró', $admin);
    DB::table('sec_usuarios')->where('id', $usuario->id)->update(['state' => false, 'ultima_actividad_en' => now()->subDays(390)]);

    app()->tag(ParticipanteQueFalla::class, 'eliminacion.participantes');
    ParticipanteQueFalla::$usuarioId = $usuario->id;
    expect(fn () => app(AccionesSobreCuenta::class)->eliminar($sujeto, 'sin_actividad', 'Zulema no volvió', $admin))
        ->toThrow(AccionRechazada::class, __('indicadores.rechazo.eliminacion_fallida'));
    expect(DB::table('sec_usuarios')->where('id', $usuario->id)->value('email'))->toBe('cliente@correo.test')
        ->and(DB::table('sec_eliminaciones')->count())->toBe(0)
        ->and(DB::table('ind_acciones')->where('accion', 'eliminar')->count())->toBe(0);

    ParticipanteQueFalla::$usuarioId = 0;
    app(AccionesSobreCuenta::class)->eliminar($sujeto, 'sin_actividad', 'Zulema no volvió', $admin);

    expect(DB::table('sec_eliminaciones')->value('estado'))->toBe('ejecutada')
        ->and(DB::table('plt_bitacoras')->get()->filter(fn ($f) => preg_match('/zulema|quiroga/i', (string) $f->despues))->map(fn ($f) => $f->tabla.' '.$f->despues)->values()->all())->toBe([])
        ->and(restosPersonales())->toBe([]);
});

/** Pone en el disco cada archivo que la cuenta de prueba menciona, con un derivado. @return list<string> */
function archivosEnDisco(): array
{
    $rutas = ['a.jpg', 'd.jpg', 'e.jpg', 'f.jpg'];
    foreach ($rutas as $ruta) {
        Storage::disk((string) config('medios.disco'))->put($ruta, 'x');
    }

    return $rutas;
}

function quedan(array $rutas): int
{
    return count(array_filter($rutas, fn (string $ruta): bool => Storage::disk((string) config('medios.disco'))->exists($ruta)));
}

it('los archivos se borran solo si la eliminación se confirma, desde el panel y desde la tarea diaria', function (string $camino) {
    Storage::fake((string) config('medios.disco'));
    $usuario = cuentaConDatos('cliente');
    $rutas = archivosEnDisco();
    $eliminar = function () use ($usuario, $camino): void {
        if ($camino === 'panel') {
            app(EliminacionPorAdministrador::class)->eliminar($usuario->id);
        } else {
            test()->artisan('cuentas:ejecutar-eliminaciones')->assertSuccessful();
        }
    };
    DB::table('sop_tickets')->update(['estado' => 'cerrado']);
    if ($camino === 'tarea') {
        pedirEliminacionVigente($usuario);
        $this->travel(8)->days();
    }

    app()->tag(ParticipanteQueFalla::class, 'eliminacion.participantes');
    ParticipanteQueFalla::$usuarioId = $usuario->id;
    rescue($eliminar, report: false);
    expect(quedan($rutas))->toBe(count($rutas));

    ParticipanteQueFalla::$usuarioId = 0;
    $eliminar();
    expect(quedan($rutas))->toBe(0);
})->with(['panel', 'tarea']);

it('si el disco falla después de confirmar, el trabajo queda en cola y termina al reintentar', function () {
    $disco = (string) config('medios.disco');
    Storage::fake($disco);
    config(['queue.default' => 'database']);
    $usuario = cuentaConDatos('cliente');
    $rutas = archivosEnDisco();
    DB::table('sop_tickets')->update(['estado' => 'cerrado']);

    app(EliminacionPorAdministrador::class)->eliminar($usuario->id);
    $trabajo = DB::table('jobs')->where('payload', 'like', '%BorrarArchivosDeCuentaEliminada%')->first();
    expect($trabajo)->not->toBeNull()
        ->and(quedan($rutas))->toBe(count($rutas))
        ->and($trabajo->payload)->not->toContain('Zulema');

    $roto = Mockery::mock(FilesystemAdapter::class);
    $roto->shouldReceive('delete')->andReturn(false);
    $roto->shouldReceive('exists')->andReturn(true);
    $sano = Storage::disk($disco);
    Storage::set($disco, $roto);
    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
    expect(DB::table('jobs')->where('payload', 'like', '%BorrarArchivosDeCuentaEliminada%')->count())->toBe(1);

    Storage::set($disco, $sano);
    $this->travel(2)->minutes();
    DB::table('jobs')->where('payload', 'not like', '%BorrarArchivosDeCuentaEliminada%')->delete();
    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
    expect(quedan($rutas))->toBe(0);
});

/**
 * Un `tercero` con titular y dos integrantes dados de alta con el caso de uso del vínculo (el del panel), cada uno con su equipo,
 * una oferta vigente y, si se pide, un trabajo adjudicado.
 *
 * @return array<string, array{usuario: int, operador: int, equipo: int, oferta: int, trabajo: ?int}>
 */
function terceroConIntegrantes(bool $conTrabajos): array
{
    $titular = registrarYVerificarPorCelular('proveedor');
    $proveedor = (int) DB::table('prv_proveedores')->where('usuario_titular_id', $titular->id)->value('id');
    DB::table('prv_proveedores')->where('id', $proveedor)->update(['tipo' => 'tercero', 'estado' => 'aprobado']);

    foreach (['ana' => '+59171000001', 'beto' => '+59171000002'] as $nombre => $telefono) {
        app(RegistrarOperador::class)->ejecutarParaProveedor($proveedor, $titular->id, ['nombre' => ucfirst($nombre), 'telefono' => $telefono]);
    }

    Schema::disableForeignKeyConstraints();
    $cliente = filaDeEliminacion('sol_clientes', ['usuario_id' => 999, 'estado' => 'aprobado']);
    $terreno = filaDeEliminacion('sol_terrenos', ['cliente_id' => $cliente]);
    $partes = [];

    foreach (DB::table('prv_operadores')->where('proveedor_id', $proveedor)->orderBy('id')->get() as $operador) {
        $quien = $operador->usuario_id === $titular->id ? 'titular' : mb_strtolower((string) DB::table('sec_usuarios')->where('id', $operador->usuario_id)->value('name'));
        $equipo = filaDeEliminacion('flo_equipos', ['proveedor_id' => $proveedor, 'operador_id' => $operador->id, 'dron_id' => filaDeEliminacion('flo_drones', ['dueno_proveedor_id' => $proveedor, 'origen' => 'externo'])]);
        $solicitud = filaDeEliminacion('sol_solicitudes_servicio', ['cliente_id' => $cliente, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida', 'estado' => 'con_ofertas']);
        $oferta = filaDeEliminacion('neg_ofertas', ['proveedor_id' => $proveedor, 'solicitud_id' => $solicitud, 'equipo_id' => $equipo, 'estado' => 'vigente', 'autor' => 'proveedor', 'precio_ha' => 50, 'vence_en' => now()->addDays(30)]);
        $trabajo = null;

        if ($conTrabajos) {
            $trabajo = filaDeEliminacion('sol_solicitudes_servicio', ['cliente_id' => $cliente, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida', 'estado' => 'adjudicada', 'proveedor_id' => $proveedor, 'equipo_id' => $equipo, 'adjudicada_en' => now()]);
            filaDeEliminacion('neg_ofertas', ['proveedor_id' => $proveedor, 'solicitud_id' => $trabajo, 'equipo_id' => $equipo, 'estado' => 'aceptada', 'autor' => 'proveedor']);
        }

        $partes[$quien] = ['usuario' => (int) $operador->usuario_id, 'operador' => (int) $operador->id, 'equipo' => $equipo, 'oferta' => $oferta, 'trabajo' => $trabajo];
    }

    Schema::enableForeignKeyConstraints();

    return $partes;
}

it('el integrante que elimina su cuenta retira y revisa solo sus ofertas y sus trabajos', function () {
    $p = terceroConIntegrantes(conTrabajos: true);
    $negociacion = app(EliminacionDeNegociaciones::class);
    $baja = app(DarDeBajaTodosMisTrabajos::class);

    expect($negociacion->impedimentos($p['ana']['usuario']))->toBe(['servicio_en_curso'])
        ->and($baja->vistaPrevia($p['ana']['usuario'])['trabajos'])->toBe(1);

    expect($baja->ejecutar($p['ana']['usuario'], 'Dejo de trabajar en la empresa'))->toBe([$p['ana']['trabajo']]);
    expect($negociacion->impedimentos($p['ana']['usuario']))->toBe([])
        ->and($negociacion->impedimentos($p['beto']['usuario']))->toBe(['servicio_en_curso']);

    // La oficina tampoco lo frena por las ofertas de otros.
    $suya = DB::table('neg_ofertas')->where('id', $p['ana']['oferta'])->value('solicitud_id');
    expect($negociacion->impedimentosDeOficina($p['ana']['usuario']))->toBe(['oferta_vigente:#'.$suya]);

    $negociacion->alSolicitar($p['ana']['usuario']);

    $estado = static fn (string $quien): string => DB::table('neg_ofertas')->where('id', $p[$quien]['oferta'])->value('estado');
    expect([$estado('ana'), $estado('beto'), $estado('titular')])->toBe(['retirada', 'vigente', 'vigente'])
        ->and(DB::table('sol_solicitudes_servicio')->whereIn('id', [$p['beto']['trabajo'], $p['titular']['trabajo']])->pluck('estado')->unique()->all())->toBe(['adjudicada']);
});

it('el titular no puede eliminar con un trabajo en marcha de cualquiera y, al eliminarse, el integrante queda vinculado', function () {
    $p = terceroConIntegrantes(conTrabajos: false);
    $titular = SecUser::query()->findOrFail($p['titular']['usuario']);
    $negociacion = app(EliminacionDeNegociaciones::class);
    Schema::disableForeignKeyConstraints();
    $trabajo = filaDeEliminacion('sol_solicitudes_servicio', ['cliente_id' => 1, 'tipo_aplicacion' => 'herbicida', 'estado' => 'adjudicada']);
    filaDeEliminacion('neg_ofertas', ['proveedor_id' => DB::table('prv_operadores')->where('id', $p['ana']['operador'])->value('proveedor_id'), 'solicitud_id' => $trabajo, 'equipo_id' => $p['ana']['equipo'], 'estado' => 'aceptada']);
    DB::table('sol_solicitudes_servicio')->where('id', $trabajo)->update(['cliente_id' => DB::table('sol_clientes')->value('id')]);
    Schema::enableForeignKeyConstraints();

    expect($negociacion->impedimentos($titular->id))->toBe(['servicio_en_curso']);

    DB::table('sol_solicitudes_servicio')->where('id', $trabajo)->update(['estado' => 'finalizada']);
    eliminarYVencer($titular);

    expect(DB::table('neg_ofertas')->whereIn('id', [$p['ana']['oferta'], $p['beto']['oferta'], $p['titular']['oferta']])->pluck('estado')->unique()->all())->toBe(['retirada'])
        ->and(DB::table('prv_operadores')->where('id', $p['ana']['operador'])->whereNull('deleted_at')->value('usuario_id'))->toBe($p['ana']['usuario'])
        ->and((bool) DB::table('sec_usuarios')->where('id', $p['ana']['usuario'])->value('state'))->toBeTrue()
        ->and(DB::table('sec_usuarios')->where('id', $p['ana']['usuario'])->value('name'))->toBe('Ana');
});

it('sin equipo, el integrante solo toca lo que ofertó él y un reclamo ajeno no lo frena', function (string $autor) {
    $p = terceroConIntegrantes(conTrabajos: true);
    // Sin equipo: lo de `ana` (la primera que no es titular) solo es suyo si ella lo ofertó.
    DB::table('neg_ofertas')->update(['equipo_id' => null]);
    DB::table('sol_solicitudes_servicio')->update(['equipo_id' => null]);
    $autorId = $autor === 'nadie' ? null : $p[$autor]['usuario'];
    DB::table('neg_ofertas')->update(['created_by' => $autorId]);
    Schema::disableForeignKeyConstraints();
    filaDeEliminacion('rcl_reclamos', ['solicitud_id' => $p['titular']['trabajo'], 'proveedor_id' => DB::table('prv_operadores')->where('id', $p['ana']['operador'])->value('proveedor_id'), 'abierta_por_usuario_id' => 999, 'cliente_usuario_id' => 999, 'estado' => 'abierta']);
    Schema::enableForeignKeyConstraints();
    $negociacion = app(EliminacionDeNegociaciones::class);
    $reclamos = app(EliminacionDeReclamos::class);
    $suyo = $autor === 'ana';

    expect($negociacion->impedimentos($p['ana']['usuario']))->toBe($suyo ? ['servicio_en_curso'] : [])
        ->and(app(DarDeBajaTodosMisTrabajos::class)->vistaPrevia($p['ana']['usuario'])['trabajos'])->toBe($suyo ? 3 : 0)
        ->and($reclamos->impedimentos($p['ana']['usuario']))->toBe($suyo ? ['reclamo_de_contraparte_abierto'] : [])
        ->and($reclamos->impedimentos($p['titular']['usuario']))->toBe(['reclamo_de_contraparte_abierto']);

    $negociacion->alSolicitar($p['ana']['usuario']);

    expect(DB::table('neg_ofertas')->where('id', $p['titular']['oferta'])->value('estado'))->toBe($suyo ? 'retirada' : 'vigente');
})->with(['titular', 'nadie', 'ana']);

it('con equipo, el reclamo del trabajo propio frena al integrante y el de otro no', function () {
    $p = terceroConIntegrantes(conTrabajos: true);
    $proveedor = DB::table('prv_operadores')->where('id', $p['ana']['operador'])->value('proveedor_id');
    Schema::disableForeignKeyConstraints();
    filaDeEliminacion('rcl_reclamos', ['solicitud_id' => $p['ana']['trabajo'], 'proveedor_id' => $proveedor, 'abierta_por_usuario_id' => 999, 'cliente_usuario_id' => 999, 'estado' => 'abierta']);
    Schema::enableForeignKeyConstraints();
    $reclamos = app(EliminacionDeReclamos::class);

    expect($reclamos->impedimentos($p['ana']['usuario']))->toBe(['reclamo_de_contraparte_abierto'])
        ->and($reclamos->impedimentos($p['beto']['usuario']))->toBe([]);
});
