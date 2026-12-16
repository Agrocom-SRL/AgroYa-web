<?php

use App\Dominios\Compartido\Aplicacion\ListarConfiguracionPorGrupo;
use App\Dominios\Compartido\Aplicacion\ResolverProveedorMapa;
use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Soporte\Esquema;

/*
 * Configuración del sistema como clave:valor: cada clave de Mapas e Integraciones se guarda y se lee por su
 * cuenta. Se puede guardar una sola sin completar las demás, un campo vacío no borra lo guardado (para eso está
 * «Eliminar», que borra una sola clave con su propia ruta), una clave inválida no frena a las otras y la pantalla
 * muestra lo guardado sin que el navegador autocomplete nada.
 */

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_plt_configuraciones_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table']);
    DB::table('plt_configuraciones')->delete();

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, ['seguridad.configuracion.ver', 'seguridad.configuracion.editar'], true);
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

    app()->setLocale('es');
    $this->withoutVite();
    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');
});

function valorConfigurado(string $clave): ?string
{
    return app(LecturaConfiguracion::class)->valor($clave);
}

/**
 * Pinta la pantalla con el estado actual de la base (mismos datos que arma el controlador).
 *
 * @param  array<string, string>  $errores
 */
function pantallaConfiguracion(string $grupo, array $errores = []): string
{
    $listar = app(ListarConfiguracionPorGrupo::class);

    view()->share('errors', (new ViewErrorBag)->put('default', new MessageBag($errores)));

    return view('seguridad::pages.configuracion.index', [
        'menu' => [], 'roles' => collect(), 'rolActivoId' => 1, 'activeRoleLabel' => 'Administrador',
        'userName' => 'Admin', 'tema' => 'light', 'zonaHoraria' => null, 'notifications' => [],
        'menuBadges' => [], 'version' => 'prueba',
        'grupos' => collect((array) config('configuracion.grupos'))->map(fn (string $g): array => [
            'clave' => $g, 'label' => __("configuracion.grupo_{$g}"), 'active' => $g === $grupo,
        ])->all(),
        'filasPorGrupo' => collect((array) config('configuracion.grupos'))->mapWithKeys(fn (string $g): array => [$g => $listar->ejecutar($g)])->all(),
        'correoDeBase' => false,
        'presetsCorreo' => (array) config('configuracion.proveedores_correo'),
        'puedeEditar' => true,
    ])->render();
}

it('guarda la llave de Google Maps', function () {
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']])
        ->assertRedirect('/panel/configuracion?grupo=mapas')->assertSessionHasNoErrors();

    expect(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234');
});

it('ningún campo de la pantalla se autocompleta y los secretos son contraseñas nuevas', function () {
    foreach (['mapas', 'correo'] as $grupo) {
        $html = pantallaConfiguracion($grupo);
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xpath = new DOMXPath($dom);

        foreach ($xpath->query('//*[starts-with(@name, "valores[")]') as $campo) {
            /** @var DOMElement $campo */
            if ($campo->tagName === 'select') {
                continue;
            }

            $esperado = $campo->getAttribute('type') === 'password' ? 'new-password' : 'off';

            expect($campo->getAttribute('autocomplete'))->toBe($esperado, $campo->getAttribute('name'))
                ->and($campo->hasAttribute('data-1p-ignore'))->toBeTrue()
                ->and($campo->getAttribute('data-lpignore'))->toBe('true')
                ->and($campo->getAttribute('id'))->toStartWith('ag-cfg-');
        }
    }
});

it('los secretos van en un campo de contraseña vacío, según el catálogo', function () {
    $html = pantallaConfiguracion('correo');
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($dom);

    foreach (['correo.password'] as $clave) {
        $campo = $xpath->query('//input[@type="password"][@name="valores['.$clave.']"]')->item(0);
        expect($campo)->not->toBeNull($clave)
            ->and($campo->getAttribute('value'))->toBe('');
    }
});

it('la llave de Maps se muestra enmascarada pero no es secreta: el mapa la sigue recibiendo', function () {
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => "AIzaLlaveDePrueba1234\n"]])->assertSessionHasNoErrors();

    $fila = collect(app(ListarConfiguracionPorGrupo::class)->ejecutar('mapas'))->keyBy('clave')['mapas.google_maps_api_key'];

    expect($fila['esSecreto'])->toBeFalse()
        ->and($fila['enmascarada'])->toBeTrue()
        ->and($fila['valorVisible'])->toBe('AIzaLlaveDePrueba1234')
        ->and($fila['ultimos4'])->toBe('1234')
        ->and(DB::table('plt_configuraciones')->where('clave', 'mapas.google_maps_api_key')->value('es_secreto'))->toBeFalsy()
        ->and(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234')
        ->and(app(ResolverProveedorMapa::class)->ejecutar())->toBe(['proveedor' => 'google', 'googleMapsApiKey' => 'AIzaLlaveDePrueba1234']);
});

it('«Eliminar» exige permiso de edición', function () {
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']]);

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return $codigoPermiso === 'seguridad.configuracion.ver';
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

    $this->delete('/panel/configuracion/mapas/mapas.google_maps_api_key')->assertForbidden();

    expect(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234');
});

it('«Eliminar» rechaza una clave fuera del catálogo o de otro grupo', function () {
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']]);

    $this->delete('/panel/configuracion/mapas/mapas.no_existe')->assertNotFound();
    $this->delete('/panel/configuracion/correo/mapas.google_maps_api_key')->assertNotFound();
    $this->delete('/panel/configuracion/otro/mapas.google_maps_api_key')->assertNotFound();

    expect(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234');
});

it('sin WhatsApp no queda la pestaña Integraciones ni su ruta (ADR 0086)', function () {
    expect(config('configuracion.grupos'))->toBe(['mapas', 'correo'])
        ->and(array_filter(array_keys((array) config('configuracion.claves')), fn (string $clave): bool => str_starts_with($clave, 'integraciones.')))->toBe([]);

    $this->post('/panel/configuracion/integraciones', ['valores' => ['integraciones.whatsapp_token' => 'x']])->assertNotFound();
    expect(DB::table('plt_configuraciones')->count())->toBe(0);
});
