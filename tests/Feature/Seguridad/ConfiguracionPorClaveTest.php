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

    config([
        'verificacion.whatsapp.phone_number_id' => null,
        'verificacion.whatsapp.token' => null,
        'verificacion.whatsapp.plantilla_nombre' => null,
        'verificacion.whatsapp.plantilla_idioma' => null,
    ]);

    app()->setLocale('es');
    $this->withoutVite();
    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');
});

/** Lo que envía el navegador: todas las claves del formulario, con las no tocadas vacías. */
function formularioIntegraciones(array $cambios = []): array
{
    return ['valores' => [
        'integraciones.whatsapp_phone_number_id' => '',
        'integraciones.whatsapp_plantilla_nombre' => '',
        'integraciones.whatsapp_plantilla_idioma' => '',
        'integraciones.whatsapp_token' => '',
        ...$cambios,
    ]];
}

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

it('guarda un solo campo de texto de Integraciones sin completar los demás', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_phone_number_id' => '123456789012345',
    ]))->assertRedirect('/panel/configuracion?grupo=integraciones')->assertSessionHasNoErrors();

    expect(valorConfigurado('integraciones.whatsapp_phone_number_id'))->toBe('123456789012345')
        ->and(DB::table('plt_configuraciones')->pluck('clave')->all())->toBe(['integraciones.whatsapp_phone_number_id']);
});

it('guarda un solo secreto de Integraciones sin completar los demás', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_token' => 'EAAG-token-de-prueba-9876',
    ]))->assertRedirect()->assertSessionHasNoErrors();

    expect(valorConfigurado('integraciones.whatsapp_token'))->toBe('EAAG-token-de-prueba-9876')
        ->and(DB::table('plt_configuraciones')->count())->toBe(1);
});

it('guarda la llave de Google Maps', function () {
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']])
        ->assertRedirect('/panel/configuracion?grupo=mapas')->assertSessionHasNoErrors();

    expect(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234');
});

it('acepta solo las claves que envía el formulario: las ausentes no se tocan', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_plantilla_nombre' => 'codigo_de_acceso',
        'integraciones.whatsapp_token' => 'EAAG-token-1111',
    ]))->assertRedirect();

    $this->post('/panel/configuracion/integraciones', ['valores' => ['integraciones.whatsapp_phone_number_id' => '555']])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(valorConfigurado('integraciones.whatsapp_plantilla_nombre'))->toBe('codigo_de_acceso')
        ->and(valorConfigurado('integraciones.whatsapp_token'))->toBe('EAAG-token-1111')
        ->and(valorConfigurado('integraciones.whatsapp_phone_number_id'))->toBe('555');
});

it('un campo vacío no borra lo guardado; «Eliminar» sí, y solo esa clave', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_plantilla_nombre' => 'codigo_de_acceso',
        'integraciones.whatsapp_plantilla_idioma' => 'es_AR',
    ]))->assertRedirect();
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']]);

    $this->post('/panel/configuracion/integraciones', formularioIntegraciones())->assertRedirect();
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => '']])->assertRedirect();

    expect(valorConfigurado('integraciones.whatsapp_plantilla_nombre'))->toBe('codigo_de_acceso')
        ->and(valorConfigurado('integraciones.whatsapp_plantilla_idioma'))->toBe('es_AR')
        ->and(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234');

    $this->delete('/panel/configuracion/integraciones/integraciones.whatsapp_plantilla_nombre')
        ->assertRedirect('/panel/configuracion?grupo=integraciones')
        ->assertSessionHas('estado', __('configuracion.eliminada', ['campo' => __('configuracion.claves')['integraciones.whatsapp_plantilla_nombre']]));

    expect(valorConfigurado('integraciones.whatsapp_plantilla_nombre'))->toBeNull()
        ->and(valorConfigurado('integraciones.whatsapp_plantilla_idioma'))->toBe('es_AR');
});

it('la pantalla muestra lo guardado: texto libre completo; secretos y llave de Maps solo con estado y últimos 4', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_plantilla_nombre' => 'codigo_de_acceso',
        'integraciones.whatsapp_token' => 'EAAG-token-de-prueba-9876',
    ]));
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']]);

    $html = pantallaConfiguracion('integraciones');

    expect($html)->toContain('value="codigo_de_acceso"')
        ->and($html)->toContain('value="AIzaLlaveDePrueba1234"')
        ->and($html)->toContain(__('configuracion.estado_configurada'))
        ->and($html)->toContain(__('configuracion.estado_termina_en', ['ultimos4' => '9876']))
        ->and($html)->toContain(__('configuracion.estado_termina_en', ['ultimos4' => '1234']))
        ->and($html)->toContain(__('configuracion.estado_sin_configurar'))
        ->and($html)->toContain('data-ag-config-quitar="integraciones.whatsapp_plantilla_nombre"')
        ->and($html)->toContain('data-ag-config-quitar="mapas.google_maps_api_key"')
        ->and($html)->toContain('/panel/configuracion/mapas/mapas.google_maps_api_key')
        ->and($html)->toContain('data-ag-toggle-password')
        ->and($html)->not->toContain('name="borrar[')
        ->and($html)->toContain('value="EAAG-token-de-prueba-9876"');
});

it('ningún campo de la pantalla se autocompleta y los secretos son contraseñas nuevas', function () {
    foreach (['mapas', 'correo', 'integraciones'] as $grupo) {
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

it('los secretos van en un campo de contraseña vacío y los cortos a media fila, según el catálogo', function () {
    $html = pantallaConfiguracion('integraciones');
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($dom);

    foreach (['integraciones.whatsapp_token', 'mapas.google_maps_api_key', 'correo.password'] as $clave) {
        $campo = $xpath->query('//input[@type="password"][@name="valores['.$clave.']"]')->item(0);
        expect($campo)->not->toBeNull($clave)
            ->and($campo->getAttribute('value'))->toBe('');
    }

    foreach (['integraciones.whatsapp_phone_number_id', 'integraciones.whatsapp_plantilla_nombre'] as $clave) {
        $contenedor = $xpath->query('//input[@name="valores['.$clave.']"]/ancestor::div[contains(@class, "ag-configuracion__campo")]')->item(0);
        expect(config('configuracion.claves')[$clave]['formato'])->toBe('corto')
            ->and($contenedor->getAttribute('class'))->not->toContain('ag-form-section__field--full');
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
    $this->delete('/panel/configuracion/integraciones/mapas.google_maps_api_key')->assertNotFound();
    $this->delete('/panel/configuracion/otro/mapas.google_maps_api_key')->assertNotFound();

    expect(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234');
});

it('guarda el Phone Number ID copiado de Meta sin los caracteres invisibles que trae', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_phone_number_id' => "\u{2068}1527528640441183\u{2069}\u{00A0}",
        'integraciones.whatsapp_plantilla_nombre' => "\u{FEFF}codigo_de_acceso\u{200B} ",
    ]))->assertRedirect()->assertSessionHasNoErrors();

    expect(valorConfigurado('integraciones.whatsapp_phone_number_id'))->toBe('1527528640441183')
        ->and(valorConfigurado('integraciones.whatsapp_plantilla_nombre'))->toBe('codigo_de_acceso');
});

it('un valor hecho solo de caracteres invisibles cuenta como vacío y no borra lo guardado', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones(['integraciones.whatsapp_phone_number_id' => '555']));
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_phone_number_id' => "\u{2069}\u{00A0}\u{200E}",
    ]))->assertSessionHasNoErrors();

    expect(valorConfigurado('integraciones.whatsapp_phone_number_id'))->toBe('555');
});

it('rechaza un Phone Number ID con letras sin frenar las demás claves', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_phone_number_id' => '15275abc',
        'integraciones.whatsapp_plantilla_nombre' => 'codigo_de_acceso',
    ]))->assertRedirect('/panel/configuracion?grupo=integraciones');

    // `assertSessionHasErrors` lee los puntos como niveles; la clave del catálogo es plana.
    expect(session('errors')->first('valores.integraciones.whatsapp_phone_number_id'))->toBe(__('configuracion.integraciones.phone_number_id_invalido'))
        ->and(DB::table('plt_configuraciones')->where('clave', 'integraciones.whatsapp_phone_number_id')->exists())->toBeFalse()
        ->and(valorConfigurado('integraciones.whatsapp_plantilla_nombre'))->toBe('codigo_de_acceso');
});
