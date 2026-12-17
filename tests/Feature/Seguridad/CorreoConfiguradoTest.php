<?php

use App\Dominios\Compartido\Aplicacion\ConfiguracionDeCorreo;
use App\Dominios\Compartido\Aplicacion\ListarConfiguracionPorGrupo;
use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;
use App\Dominios\Compartido\Infraestructura\Notificaciones\CorreoDePrueba;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Soporte\Esquema;

/*
 * Correo del sistema configurado desde el panel (Configuración > Correo): el SMTP de la base manda sobre
 * el `.env`, la contraseña de aplicación vive cifrada, la validación acota los valores, el correo de prueba
 * no filtra el mensaje del servidor y recuperar el acceso avisa cuando todavía no hay correo.
 */

const CLAVE_APLICACION = 'abcd efgh ijkl mnop';

/** @var list<string> */
function permisosCorreo(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_plt_configuraciones_table', 'create_sec_usuarios_table', 'create_password_reset_tokens_table', 'create_sec_usuario_preferencias_table']);
    DB::table('plt_configuraciones')->delete();

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, permisosCorreo(), true);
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
    permisosCorreo(['seguridad.configuracion.ver', 'seguridad.configuracion.editar']);

    app()->setLocale('es');
    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');
});

function guardarCorreo(array $cambios = []): array
{
    return [
        'valores' => [
            'correo.remitente' => 'agroya@gmail.com',
            'correo.password' => CLAVE_APLICACION,
            'correo.remitente_nombre' => 'AgroYa',
            ...$cambios,
        ],
    ];
}

function guardarFila(string $clave, string $valor): void
{
    Configuracion::query()->create(['clave' => $clave, 'grupo' => 'correo', 'es_secreto' => $clave === 'correo.password', 'valor' => $valor]);
}

function migracionDelCorreo(): object
{
    return require database_path('migrations/2027_01_20_100000_simplifica_la_configuracion_de_correo.php');
}

it('sin correo en la base no toca el mailer del .env', function () {
    config(['mail.default' => 'array']);
    $correo = app(ConfiguracionDeCorreo::class);

    $correo->aplicar();

    expect($correo->definidaEnBase())->toBeFalse()
        ->and(config('mail.default'))->toBe('array')
        ->and($correo->estaConfigurado())->toBeTrue();

    config(['mail.default' => 'log']);
    expect($correo->estaConfigurado())->toBeFalse();
});

it('con remitente y sin contraseña sigue sin configurar', function () {
    config(['mail.default' => 'array']);
    guardarFila('correo.remitente', 'agroya@gmail.com');
    $correo = app(ConfiguracionDeCorreo::class);

    $correo->aplicar();

    expect($correo->definidaEnBase())->toBeFalse()->and(config('mail.default'))->toBe('array');
});

it('guarda el correo, cifra la contraseña y conecta a Gmail por SSL en el 465 con el remitente como usuario', function () {
    $this->post('/panel/configuracion/correo', guardarCorreo(['correo.host' => 'smtp.malicioso.test']))->assertRedirect();

    $crudo = DB::table('plt_configuraciones')->where('clave', 'correo.password')->value('valor');
    expect($crudo)->not->toContain('abcd')->and($crudo)->not->toContain('mnop')
        ->and(Configuracion::query()->where('clave', 'correo.password')->first()->valor)->toBe(CLAVE_APLICACION)
        ->and(DB::table('plt_configuraciones')->pluck('clave')->sort()->values()->all())->toBe(['correo.password', 'correo.remitente', 'correo.remitente_nombre']);

    app(ConfiguracionDeCorreo::class)->aplicar();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.gmail.com')
        ->and(config('mail.mailers.smtp.port'))->toBe(465)
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps')
        ->and(config('mail.mailers.smtp.username'))->toBe('agroya@gmail.com')
        ->and(config('mail.mailers.smtp.password'))->toBe('abcdefghijklmnop')
        ->and(config('mail.from.address'))->toBe('agroya@gmail.com')
        ->and(config('mail.from.name'))->toBe('AgroYa');
});

it('dejar la contraseña vacía conserva la guardada y «Eliminar» la elimina', function () {
    $this->post('/panel/configuracion/correo', guardarCorreo())->assertRedirect();
    $this->post('/panel/configuracion/correo', guardarCorreo(['correo.password' => '']))->assertRedirect();

    expect(Configuracion::query()->where('clave', 'correo.password')->first()->valor)->toBe(CLAVE_APLICACION);

    $this->delete('/panel/configuracion/correo/correo.password')->assertRedirect('/panel/configuracion?grupo=correo');

    expect(Configuracion::query()->where('clave', 'correo.password')->first()->valor)->toBeNull();
});

it('valida el remitente y el nombre', function (string $clave, string $valor) {
    $this->post('/panel/configuracion/correo', guardarCorreo([$clave => $valor]))->assertRedirect();

    // `assertSessionHasErrors` lee los puntos como niveles; la clave del catálogo es plana.
    expect(session('errors')->keys())->toContain("valores.{$clave}");

    expect(DB::table('plt_configuraciones')->count())->toBe(0);
})->with([
    'remitente inválido' => ['correo.remitente', 'no-es-correo'],
    'remitente vacío' => ['correo.remitente', ''],
    'nombre con salto de línea' => ['correo.remitente_nombre', "Dron\nAgro"],
]);

it('el correo de prueba va al correo de quien pulsa y nunca muestra la contraseña', function () {
    Notification::fake();
    config(['mail.default' => 'array']);

    $this->post('/panel/configuracion/correo/prueba')
        ->assertRedirect(route('panel.configuracion.index', ['grupo' => 'correo']))
        ->assertSessionHas('correo_prueba.ok', true);

    Notification::assertSentOnDemand(CorreoDePrueba::class, fn ($n, $canales, $destino) => $destino->routes['mail'] === 'admin@correo.test');
});

it('un servidor que no responde da un error legible sin el mensaje del servidor ni la clave', function () {
    // La conexión es fija: para simular Gmail caído se apunta a un puerto cerrado.
    config(['configuracion.correo_gmail' => ['servidor' => '127.0.0.1', 'puerto' => 1]]);
    $this->post('/panel/configuracion/correo', guardarCorreo())->assertRedirect();

    $respuesta = $this->post('/panel/configuracion/correo/prueba');
    $mensaje = session('correo_prueba.mensaje');

    $respuesta->assertSessionHas('correo_prueba.ok', false);
    expect($mensaje)->toBe(__('configuracion.correo_prueba.error.conexion'))
        ->and($mensaje)->not->toContain('mnop')->and($mensaje)->not->toContain('127.0.0.1');
});

it('sin permiso de editar no guarda ni envía pruebas', function () {
    permisosCorreo(['seguridad.configuracion.ver']);

    $this->post('/panel/configuracion/correo', guardarCorreo())->assertForbidden();
    $this->post('/panel/configuracion/correo/prueba')->assertForbidden();
});

it('recuperar el acceso avisa si el correo no está configurado, igual para cualquier cuenta', function () {
    config(['mail.default' => 'log']);

    $this->post('/recuperar', ['email' => 'quien@sea.test'])
        ->assertRedirect(route('login.form'));

    expect(session('errors')->first('email'))->toBe(__('seguridad.recuperar.correo_no_configurado'));
});

it('recuperar el acceso responde el mismo mensaje exista o no la cuenta', function () {
    config(['mail.default' => 'array']);

    $this->post('/recuperar', ['email' => 'nadie@sea.test'])
        ->assertRedirect(route('login.form'))
        ->assertSessionHas('estado', __('seguridad.recuperar.estado_generico'));
});

it('la migración pasa el usuario viejo al remitente y borra proveedor, servidor, puerto, cifrado y usuario', function () {
    foreach (['correo.proveedor' => 'otro', 'correo.host' => 'smtp.ejemplo.com', 'correo.puerto' => '465', 'correo.cifrado' => 'ssl', 'correo.usuario' => 'info@empresa.com', 'correo.password' => CLAVE_APLICACION] as $clave => $valor) {
        guardarFila($clave, $valor);
    }

    migracionDelCorreo()->up();
    migracionDelCorreo()->up();

    expect(DB::table('plt_configuraciones')->pluck('clave')->sort()->values()->all())->toBe(['correo.password', 'correo.remitente'])
        ->and(Configuracion::query()->where('clave', 'correo.remitente')->first()->valor)->toBe('info@empresa.com')
        ->and(app(ConfiguracionDeCorreo::class)->definidaEnBase())->toBeTrue();
});

it('la migración deja como remitente la cuenta que iniciaba sesión, aunque hubiera otro remitente', function () {
    guardarFila('correo.usuario', 'cuenta@gmail.com');
    guardarFila('correo.remitente', 'no-responder@agrocom.demo');

    migracionDelCorreo()->up();

    expect(Configuracion::query()->where('clave', 'correo.remitente')->first()->valor)->toBe('cuenta@gmail.com')
        ->and(Configuracion::query()->where('clave', 'correo.usuario')->exists())->toBeFalse();
});

it('la migración no toca el remitente si el usuario viejo no es un correo', function () {
    guardarFila('correo.usuario', 'usuario-sin-arroba');
    guardarFila('correo.remitente', 'alias@gmail.com');

    migracionDelCorreo()->up();

    expect(Configuracion::query()->where('clave', 'correo.remitente')->first()->valor)->toBe('alias@gmail.com');
});

it('la migración borra el remitente de la demo y conserva el que cargó el administrador', function () {
    guardarFila('correo.remitente', 'no-responder@agrocom.demo');
    $quitar = fn () => (require database_path('migrations/2027_01_21_100000_quita_el_remitente_demo_del_correo.php'))->up();

    $quitar();
    $quitar();
    expect(Configuracion::query()->where('clave', 'correo.remitente')->exists())->toBeFalse();

    guardarFila('correo.remitente', 'cuenta@gmail.com');
    $quitar();
    expect(Configuracion::query()->where('clave', 'correo.remitente')->first()->valor)->toBe('cuenta@gmail.com');
});

it('la pestaña Correo no trae avisos: el estado lo da la etiqueta de la contraseña', function () {
    $vistas = base_path('app/Dominios/Seguridad/Infraestructura/Http/Views/pages/configuracion/');

    expect(file_get_contents($vistas.'_correo.blade.php'))->not->toContain('alert-strip')
        ->and(file_get_contents($vistas.'index.blade.php'))->not->toContain('aviso_produccion')
        ->and(trans('configuracion.correo'))->not->toHaveKey('aviso_produccion')->not->toHaveKey('sin_servidor_guardado');
});

it('la pestaña Correo ya no trae la guía de Gmail', function () {
    expect(trans('configuracion.correo'))->not->toHaveKey('guia_titulo')
        ->and(file_get_contents(base_path('app/Dominios/Seguridad/Infraestructura/Http/Views/pages/configuracion/_correo.blade.php')))->not->toContain('guia');
});

it('distingue guardado en el panel, tomado del servidor y sin configurar sin exponer el respaldo', function () {
    $filas = fn (string $grupo) => collect(app(ListarConfiguracionPorGrupo::class)->ejecutar($grupo))->keyBy('clave');

    config(['mail.mailers.smtp.password' => 'secreto-del-env-9876']);
    $correo = $filas('correo')['correo.password'];
    expect($correo['origen'])->toBe('servidor')
        ->and($correo['configurada'])->toBeFalse()
        ->and($correo['ultimos4'])->toBeNull()
        ->and(json_encode($correo))->not->toContain('9876');

    config(['mail.mailers.smtp.password' => null]);
    expect($filas('correo')['correo.password']['origen'])->toBe('ninguno');

    $this->post('/panel/configuracion/correo', guardarCorreo())->assertRedirect();
    $guardada = $filas('correo')['correo.password'];
    expect($guardada['origen'])->toBe('panel')->and($guardada['configurada'])->toBeTrue();

    // Fila con valor vacío cuenta como sin valor y cae al respaldo.
    config(['mail.mailers.smtp.password' => 'otro-valor']);
    DB::table('plt_configuraciones')->where('clave', 'correo.password')->update(['valor' => Crypt::encryptString('')]);
    expect($filas('correo')['correo.password']['origen'])->toBe('servidor');
});
