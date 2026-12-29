<?php

use App\Dominios\Seguridad\Aplicacion\EliminarMiCuenta;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
});

/** Inserta una fila llenando solo lo obligatorio que no se indique. */
function fila(string $tabla, array $datos): int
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
        $persona = fila('sec_personas', ['documento_numero' => '9988776', 'nombres' => 'Zulema', 'apellidos' => 'Quiroga']);
        DB::table('sec_usuarios')->where('id', $id)->update(['persona_id' => $persona]);
    }

    if ($tipo === 'cliente') {
        $terreno = fila('sol_terrenos', ['cliente_id' => $ficha->id]);
        fila('sol_terreno_fotos', ['terreno_id' => $terreno, 'archivo' => 'a.jpg']);
        $solicitud = fila('sol_solicitudes_servicio', ['cliente_id' => $ficha->id, 'terreno_id' => $terreno, 'estado' => 'finalizada']);
    } else {
        $dron = fila('flo_drones', ['dueno_proveedor_id' => $ficha->id]);
        fila('flo_dron_fotos', ['dron_id' => $dron, 'archivo' => 'b.jpg']);
        fila('ver_documentos', ['sujeto_tipo' => 'dron', 'sujeto_id' => $dron, 'archivo_ref' => 'c.jpg']);
        $solicitud = fila('sol_solicitudes_servicio', ['cliente_id' => fila('sol_clientes', ['usuario_id' => 999]), 'estado' => 'finalizada']);
        fila('neg_ofertas', ['proveedor_id' => $ficha->id, 'solicitud_id' => $solicitud, 'estado' => 'aceptada']);
    }

    fila('neg_mensajes', ['autor_usuario_id' => $id, 'solicitud_id' => $solicitud, 'tipo' => 'texto', 'texto' => 'Zulema escribe']);
    fila('neg_mensajes', ['autor_usuario_id' => $id, 'solicitud_id' => $solicitud, 'tipo' => 'foto', 'archivo' => 'd.jpg']);
    fila('sol_solicitud_avances', ['solicitud_id' => $solicitud, 'archivo' => 'e.jpg', 'autor_usuario_id' => $id]);
    $ticket = fila('sop_tickets', ['usuario_id' => $id, 'asunto' => 'Zulema', 'detalle' => 'Zulema']);
    $mensaje = fila('sop_mensajes', ['ticket_id' => $ticket, 'autor_usuario_id' => $id, 'texto' => 'Zulema']);
    fila('sop_adjuntos', ['ticket_id' => $ticket, 'mensaje_id' => $mensaje, 'archivo' => 'f.jpg']);
    $reclamo = fila('rcl_reclamos', ['abierta_por_usuario_id' => $id, 'solicitud_id' => $solicitud, 'estado' => 'resuelta', 'detalle' => 'Zulema']);
    fila('rcl_mensajes', ['reclamo_id' => $reclamo, 'autor_usuario_id' => $id, 'texto' => 'Zulema']);
    fila('cal_calificaciones', ['autor_usuario_id' => $id, 'solicitud_id' => $solicitud, 'comentario' => 'Zulema']);
    fila('cal_penalizaciones', ['autor_usuario_id' => $id, 'cuenta_usuario_id' => $id, 'solicitud_id' => $solicitud, 'motivo' => 'Zulema']);
    fila('ntf_notificaciones', ['usuario_id' => $id]);
    fila('sec_contactos_referencia', ['usuario_id' => $id, 'nombre' => 'Zulema']);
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
