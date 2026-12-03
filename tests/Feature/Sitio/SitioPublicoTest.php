<?php

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Dominio\PermisosReservados;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Soporte\Esquema;

/*
 * Sitio público de AgroYa (inicio, soporte y eliminación de cuenta) y la página
 * del panel «Datos de la empresa» que lo alimenta: las páginas responden sin
 * sesión, lo guardado en el panel se ve en el sitio y en las páginas legales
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
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_user_table', 'agrega_tipo_cuenta_a_sec_user', 'create_sec_user_preferencia_table', 'create_sec_datos_sitio_table']);
    DB::table('sec_datos_sitio')->delete();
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
    permisosDatosEmpresa(['seguridad.datos_empresa.ver', 'seguridad.datos_empresa.editar']);

    $this->withoutVite();
    app()->setLocale('es');
    app()->setFallbackLocale('es');
});

function comoAdministradorDelPanel(): void
{
    test()->withoutMiddleware();
    test()->actingAs((new SecUser)->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');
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

it('explica la eliminación desde la app con los días de arrepentimiento', function () {
    $this->get('/eliminar-cuenta')
        ->assertOk()
        ->assertSee('Perfil › Privacidad y datos')
        ->assertSee(config('legal.eliminacion_gracia_dias').' días para arrepentirte');
});

it('guarda los datos de la empresa desde el panel y el sitio los muestra al instante', function () {
    // Se lee una vez antes de guardar para que la caché quede con la fila vacía.
    $this->get('/soporte')->assertOk()->assertDontSee('soporte@agroya.test');

    comoAdministradorDelPanel();

    $this->post('/panel/datos-empresa', [
        'razon_social' => 'Agrocom S.R.L.',
        'nit' => '123456789',
        'correo_soporte' => 'soporte@agroya.test',
        'ciudad' => 'Santa Cruz de la Sierra',
        'play_cliente_url' => 'https://play.google.com/store/apps/details?id=com.agrocom.agroya.cliente',
    ])->assertRedirect(route('panel.datos-empresa.index'));

    expect(SecDatosSitio::query()->count())->toBe(1);

    $this->get('/soporte')->assertOk()->assertSee('soporte@agroya.test')->assertSee('mailto:soporte@agroya.test', false);
    $this->get('/privacidad')->assertOk()->assertSee('Agrocom S.R.L.')->assertSee('soporte@agroya.test');

    // El inicio público es para quien no tiene sesión en el panel.
    auth('interno')->logout();
    $this->get('/')->assertOk()
        ->assertSee('https://play.google.com/store/apps/details?id=com.agrocom.agroya.cliente', false)
        ->assertSee('NIT 123456789');
});

it('oculta un dato que se vació en vez de mostrar un marcador', function () {
    comoAdministradorDelPanel();

    $this->post('/panel/datos-empresa', ['correo_soporte' => 'soporte@agroya.test'])->assertRedirect();
    $this->get('/soporte')->assertSee('soporte@agroya.test');

    $this->post('/panel/datos-empresa', ['correo_soporte' => ''])->assertRedirect();

    expect(SecDatosSitio::query()->value('correo_soporte'))->toBeNull();
    $this->get('/soporte')->assertOk()->assertDontSee('soporte@agroya.test')->assertDontSee('mailto:', false);
    $this->get('/eliminar-cuenta')->assertOk()->assertDontSee('data-ag-correo-eliminacion', false);
});

it('abre la pantalla del panel con los campos, y sin el botón de guardar si solo puede ver', function () {
    comoAdministradorDelPanel();
    // Sin middleware no corre ShareErrorsFromSession: la vista igual espera `$errors`.
    View::share('errors', new ViewErrorBag);

    $pantalla = $this->get('/panel/datos-empresa')->assertOk()
        ->assertSee(__('datos_empresa.titulo'))
        ->assertSee('name="correo_soporte"', false)
        ->assertSee('name="play_operador_url"', false)
        ->assertSee(__('ui.action.save'));

    if ($ruta = getenv('CAPTURA_DATOS_EMPRESA')) {
        file_put_contents($ruta, $pantalla->getContent());
    }

    permisosDatosEmpresa(['seguridad.datos_empresa.ver']);
    $this->get('/panel/datos-empresa')->assertOk()->assertDontSee('type="submit"', false);

    permisosDatosEmpresa([]);
    $this->get('/panel/datos-empresa')->assertForbidden();
});

it('no deja guardar sin el permiso de editar', function () {
    comoAdministradorDelPanel();
    permisosDatosEmpresa(['seguridad.datos_empresa.ver']);

    $this->post('/panel/datos-empresa', ['correo_soporte' => 'intruso@correo.test'])->assertForbidden();

    expect(SecDatosSitio::query()->count())->toBe(0);
});

it('rechaza un enlace de tienda que no es una dirección web', function () {
    comoAdministradorDelPanel();

    $this->postJson('/panel/datos-empresa', ['play_cliente_url' => 'no es una url'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('play_cliente_url');

    expect(SecDatosSitio::query()->count())->toBe(0);
});

it('reserva la edición al administrador', function () {
    expect(PermisosReservados::esReservado('seguridad.datos_empresa.editar'))->toBeTrue();
});
