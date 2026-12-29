<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Notificaciones\Contratos\LecturaNotificaciones;
use App\Dominios\Seguridad\Aplicacion\DatosPublicosDeLaEmpresa;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Dominio\PermisosReservados;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;

/*
 * Sitio público de AgroYa (inicio, soporte y eliminación de cuenta) y lo que lo
 * alimenta en el panel, todo en Organización: razón social y NIT en
 * razón social, NIT, nombre, correo, teléfono y dirección en «Empresa», y
 * WhatsApp, ciudad, dominio y tiendas en «Sitio público». Las páginas responden
 * sin sesión, lo guardado en cualquiera de las tres pestañas se ve en el sitio
 * sin esperar a que venza la caché, lo vacío no se muestra y solo quien tiene
 * el permiso de editar guarda.
 */

/** @var list<string> */
function permisosDatosEmpresa(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table',
        'create_sec_permisos_table', 'create_sec_menus_table', 'create_sec_roles_table', 'create_sec_rol_permisos_table', 'create_sec_usuario_roles_table',
        'create_sec_datos_empresa_table', 'create_sec_datos_fiscales_table', 'create_sec_datos_sitio_table',
        'unifica_datos_fiscales_en_datos_empresa',
    ]);
    foreach (['sec_datos_sitio', 'sec_datos_empresa'] as $tabla) {
        DB::table($tabla)->delete();
    }
    cache()->flush();

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, permisosDatosEmpresa(), true);
        }

        public function cascara(Request $request): array
        {
            return ['tema' => 'light', 'menu' => [], 'roles' => [], 'rolActivoId' => 1, 'activeRoleLabel' => 'Administrador', 'userName' => 'Admin', 'notifications' => [], 'menuBadges' => [], 'version' => 'v1'];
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
    // La cáscara del panel (Organización) pide estas dos lecturas de otros módulos.
    app()->instance(LecturaContextoSolicitudes::class, new class implements LecturaContextoSolicitudes
    {
        public function porIds(array $ids): array
        {
            return [];
        }

        public function conteoPorEstado(): array
        {
            return [];
        }
    });
    app()->instance(LecturaNotificaciones::class, new class implements LecturaNotificaciones
    {
        public function recientesDe(int $usuarioId, int $limite): array
        {
            return [];
        }
    });
    permisosDatosEmpresa(['seguridad.organizacion.ver', 'seguridad.organizacion.editar']);

    $this->withoutVite();
    app()->setLocale('es');
    app()->setFallbackLocale('es');
});

function comoAdministradorDelPanel(): void
{
    // La sesión se queda (el rol activo vive en ella); fuera el CSRF, el rol activo y la pila de navegación.
    test()->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class]);
    test()->withSession(['sec_rol_activo_id' => 1]);
    test()->actingAs((new SecUser)->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');
}

/** Razón social, NIT y jurisdicción se cargan fuera del panel (ADR 0114). */
function datosDelTitular(array $datos): void
{
    SecDatosEmpresa::query()->firstOrFail()->update($datos);
    app(DatosPublicosDeLaEmpresa::class)->olvidar();
}

dataset('páginas del sitio', [
    'inicio' => ['/', 'sitio.inicio', 'sitio.inicio.hero.titulo'],
    'soporte' => ['/soporte', 'sitio.soporte', 'sitio.soporte.titulo'],
    'eliminar cuenta' => ['/eliminar-cuenta', 'sitio.eliminar-cuenta', 'sitio.eliminar_cuenta.titulo'],
]);

it('responde sin sesión, con su título y sin marcadores sin resolver', function (string $ruta, string $nombre, string $clave) {
    $this->get($ruta)
        ->assertOk()
        ->assertSee(__($clave))
        ->assertSee(route('legal.privacidad'), false)
        ->assertSee(route('sitio.eliminar-cuenta'), false)
        ->assertDontSee(':titular')
        ->assertDontSee(':gracia')
        ->assertDontSee(':dias');

    $autenticacion = collect(Route::getRoutes()->getByName($nombre)?->gatherMiddleware() ?? [])
        ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'auth'));

    expect($autenticacion)->toBeEmpty();
})->with('páginas del sitio');

it('ofrece el acceso al panel en la cabecera además del pie', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $enlace = '<a class="s-cabecera__acceso" href="'.route('login.form').'">'.e(__('sitio.comun.pie.acceso_equipo')).'</a>';

    expect(str($html)->between('<header class="s-cabecera">', '</header>')->toString())->toContain($enlace)
        ->and(str($html)->between('<footer class="s-pie">', '</footer>')->toString())->toContain(route('login.form'));
});

it('explica la eliminación desde la app con los días de arrepentimiento', function () {
    $this->get('/eliminar-cuenta')
        ->assertOk()
        ->assertSee('Perfil › Privacidad y datos')
        ->assertSee(config('legal.eliminacion_gracia_dias').' días para arrepentirte');
});

it('el sitio toma cada dato de su única pestaña y lo muestra al instante', function () {
    // Se lee una vez antes de guardar para que la caché quede con las filas vacías.
    $this->get('/soporte')->assertOk()->assertDontSee('soporte@agroya.test');

    comoAdministradorDelPanel();

    $this->post('/panel/organizacion/empresa', [
        'nombre' => 'AgroYa', 'rubro' => 'Servicios agrícolas', 'email' => 'soporte@agroya.test',
        'telefono' => '+591 70000000', 'direccion' => 'Av. Banzer 123',
    ])->assertRedirect(route('panel.organizacion.index'));

    datosDelTitular(['razon_social' => 'Agrocom S.R.L.', 'nit' => '123456789', 'jurisdiccion' => 'Santa Cruz de la Sierra']);

    $this->post('/panel/organizacion/sitio', [
        'ciudad' => 'Santa Cruz de la Sierra',
        'play_cliente_url' => 'https://play.google.com/store/apps/details?id=com.agrocom.agroya.cliente',
    ])->assertRedirect(route('panel.organizacion.index', ['tab' => 'sitio']));

    expect(SecDatosSitio::query()->count())->toBe(1);

    $this->get('/soporte')->assertOk()
        ->assertSee('soporte@agroya.test')->assertSee('mailto:soporte@agroya.test', false)
        ->assertSee('Av. Banzer 123')->assertSee('Santa Cruz de la Sierra');
    $this->get('/privacidad')->assertOk()->assertSee('Agrocom S.R.L.')->assertSee('soporte@agroya.test');

    // El inicio público es para quien no tiene sesión en el panel.
    auth('interno')->logout();
    $this->get('/')->assertOk()
        ->assertSee('https://play.google.com/store/apps/details?id=com.agrocom.agroya.cliente', false)
        ->assertSee('NIT 123456789');
});

it('no repite en la tabla del sitio los datos de la empresa', function () {
    $columnas = Schema::getColumnListing('sec_datos_sitio');

    expect($columnas)->not->toContain('razon_social', 'nit', 'correo_soporte', 'telefono_soporte', 'whatsapp_soporte', 'direccion', 'nombre', 'email', 'telefono')
        ->and(SecDatosSitio::CAMPOS)->toBe([
            'ciudad', 'url_publica',
            'play_cliente_url', 'play_operador_url', 'appstore_cliente_url', 'appstore_operador_url',
        ]);
});

it('oculta un dato que se vació en vez de mostrar un marcador', function () {
    comoAdministradorDelPanel();

    $this->post('/panel/organizacion/sitio', ['ciudad' => 'Montero de Prueba'])->assertRedirect();
    $this->get('/soporte')->assertSee('Montero de Prueba');

    $this->post('/panel/organizacion/sitio', ['ciudad' => ''])->assertRedirect();

    expect(SecDatosSitio::query()->value('ciudad'))->toBeNull();
    $this->get('/soporte')->assertOk()->assertDontSee('Montero de Prueba');
});

it('abre la pestaña «Sitio público» con sus campos y el origen de lo demás, sin guardar si solo puede ver', function () {
    comoAdministradorDelPanel();

    $pantalla = $this->get('/panel/organizacion?tab=sitio')->assertOk()
        ->assertSee(__('seguridad.organizacion.tab_sitio'))
        ->assertDontSee('name="whatsapp_soporte"', false)
        ->assertSee('name="ciudad"', false)
        ->assertSee('name="play_operador_url"', false)
        ->assertDontSee('name="correo_soporte"', false)
        ->assertSee(__('seguridad.organizacion.sitio_editar_en_organizacion'))
        ->assertSee(route('panel.organizacion.sitio.actualizar'), false);

    if ($ruta = getenv('CAPTURA_DATOS_EMPRESA')) {
        file_put_contents($ruta, $pantalla->getContent());
    }

    permisosDatosEmpresa(['seguridad.organizacion.ver']);
    $this->get('/panel/organizacion?tab=sitio')->assertOk()->assertDontSee('type="submit"', false);

    permisosDatosEmpresa([]);
    $this->get('/panel/organizacion?tab=sitio')->assertForbidden();
});

it('no deja guardar sin el permiso de editar', function () {
    comoAdministradorDelPanel();
    permisosDatosEmpresa(['seguridad.organizacion.ver']);

    $this->post('/panel/organizacion/sitio', ['ciudad' => 'Intrusa'])->assertForbidden();

    expect(SecDatosSitio::query()->count())->toBe(0);
});

it('rechaza un enlace de tienda que no es una dirección web', function () {
    comoAdministradorDelPanel();

    $this->postJson('/panel/organizacion/sitio', ['play_cliente_url' => 'no es una url'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('play_cliente_url');

    expect(SecDatosSitio::query()->count())->toBe(0);
});

it('reserva la edición al administrador', function () {
    expect(PermisosReservados::esReservado('seguridad.organizacion.editar'))->toBeTrue();
});

it('guarda el logo subido, lo entrega desde el panel sin depender de public/storage y suma al perfil completo', function () {
    Storage::fake('public');
    comoAdministradorDelPanel();

    $this->get('/panel/organizacion')->assertOk()->assertSee('0 de 6 campos');

    $this->post('/panel/organizacion/empresa', [
        'nombre' => 'Agrocom', 'rubro' => 'Drones',
        'logo' => UploadedFile::fake()->image('marca.png', 300, 120),
    ])->assertRedirect(route('panel.organizacion.index'))->assertSessionHasNoErrors();

    $ruta = SecDatosEmpresa::query()->value('logo_path');
    expect($ruta)->toStartWith('logos/empresa/logo-');
    Storage::disk('public')->assertExists($ruta);

    $this->get('/panel/organizacion')
        ->assertOk()
        ->assertSee(route('panel.organizacion.logo'), false)
        ->assertSee('3 de 6 campos')
        ->assertDontSee('Plan de suscripción')
        ->assertDontSee('Funcionalidades');
    $this->get('/panel/organizacion/logo')->assertOk()->assertHeader('content-type', 'image/png');
});

it('el perfil completo llega al cien por ciento con todos los campos cargados', function () {
    Storage::fake('public');
    comoAdministradorDelPanel();

    $this->post('/panel/organizacion/empresa', [
        'nombre' => 'Agrocom', 'rubro' => 'Drones', 'email' => 'a@agrocom.test',
        'telefono' => '70000000', 'direccion' => 'Av. Banzer',
        'logo' => UploadedFile::fake()->image('marca.jpg'),
    ])->assertSessionHasNoErrors();

    $this->get('/panel/organizacion')->assertOk()->assertSee('6 de 6 campos');
});

it('rechaza un logo que no es imagen y no pierde lo guardado', function () {
    Storage::fake('public');
    comoAdministradorDelPanel();

    $this->post('/panel/organizacion/empresa', [
        'nombre' => 'Agrocom', 'rubro' => 'Drones',
        'logo' => UploadedFile::fake()->create('virus.exe', 10),
    ])->assertSessionHasErrors('logo');

    expect(SecDatosEmpresa::query()->count())->toBe(0);
});

it('omite la cláusula del domicilio cuando falta la dirección', function () {
    config(['legal.direccion' => null]);
    comoAdministradorDelPanel();

    $this->post('/panel/organizacion/empresa', [
        'nombre' => 'AgroYa', 'rubro' => 'Servicios agrícolas', 'direccion' => '',
    ])->assertRedirect();

    $this->get('/privacidad')->assertOk()
        ->assertSee('Responsable de los datos')
        ->assertDontSee('con domicilio en')
        ->assertDontSee('domicilio en .');

    $this->post('/panel/organizacion/empresa', [
        'nombre' => 'AgroYa', 'rubro' => 'Servicios agrícolas', 'direccion' => 'Av. Banzer 123',
    ])->assertRedirect();

    $this->get('/privacidad')->assertOk()->assertSee('con domicilio en Av. Banzer 123');
});

it('no duplica el punto cuando la razón social ya termina en punto', function () {
    comoAdministradorDelPanel();

    $this->post('/panel/organizacion/empresa', [
        'nombre' => 'AgroYa', 'rubro' => 'Servicios agrícolas',
    ])->assertRedirect();
    datosDelTitular(['razon_social' => 'Agrocom S.R.L.', 'nit' => '123456789']);

    $this->get('/privacidad')->assertOk()
        ->assertSee('Agrocom S.R.L. Todos los derechos reservados.')
        ->assertDontSee('S.R.L..');
    auth('interno')->logout();
    $this->get('/')->assertOk()->assertDontSee('S.R.L..');
});

it('la jurisdicción guardada manda sobre el entorno y razón social y NIT son opcionales', function () {
    comoAdministradorDelPanel();
    config(['legal.empresa.jurisdiccion' => 'La Paz']);

    $this->post('/panel/organizacion/empresa', ['nombre' => 'AgroYa', 'rubro' => 'Servicios'])->assertSessionHasNoErrors();
    $this->get('/terminos')->assertOk()->assertSee('tribunales de La Paz');

    datosDelTitular(['jurisdiccion' => 'Santa Cruz de la Sierra']);
    $this->get('/terminos')->assertOk()->assertSee('tribunales de Santa Cruz de la Sierra')->assertDontSee('tribunales de La Paz');
});

it('guardar el formulario no toca razón social, NIT ni jurisdicción, aunque se envíen a mano', function () {
    comoAdministradorDelPanel();
    $titular = ['razon_social' => 'Agrocom S.R.L.', 'nit' => '123456789', 'jurisdiccion' => 'Santa Cruz de la Sierra'];
    $empresa = ['nombre' => 'AgroYa', 'rubro' => 'Servicios'];
    $this->post('/panel/organizacion/empresa', $empresa)->assertSessionHasNoErrors();
    datosDelTitular($titular);
    $documentos = fn (): array => array_map(
        fn (string $ruta): string => preg_replace('/(csrf-token" content|name="_token" value)="[^"]*"/', '', $this->get($ruta)->assertOk()->getContent()),
        ['/privacidad', '/terminos'],
    );
    $antes = $documentos();

    $this->post('/panel/organizacion/empresa', $empresa)->assertSessionHasNoErrors();
    $this->post('/panel/organizacion/empresa', $empresa + ['razon_social' => 'Otra S.A.', 'nit' => '999', 'jurisdiccion' => ''])
        ->assertSessionHasNoErrors();

    expect(SecDatosEmpresa::query()->first()->only(array_keys($titular)))->toBe($titular)
        ->and($documentos())->toBe($antes);
});

it('no muestra razón social, NIT ni jurisdicción en el panel', function () {
    comoAdministradorDelPanel();
    $this->post('/panel/organizacion/empresa', ['nombre' => 'AgroYa', 'rubro' => 'Servicios'])->assertSessionHasNoErrors();
    datosDelTitular(['razon_social' => 'Titular Reservado S.R.L.', 'nit' => '555000111', 'jurisdiccion' => 'Montero']);

    foreach (['/panel/organizacion', '/panel/organizacion?tab=sitio'] as $ruta) {
        $this->get($ruta)->assertOk()
            ->assertDontSee('name="razon_social"', false)->assertDontSee('name="nit"', false)->assertDontSee('name="jurisdiccion"', false)
            ->assertDontSee('Titular Reservado')->assertDontSee('555000111');
    }
});
