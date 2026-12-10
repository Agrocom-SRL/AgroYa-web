<?php

use App\Dominios\Compartido\Aplicacion\ListarConfiguracionPorGrupo;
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
 * «Eliminar»), una clave inválida no frena a las otras y la pantalla muestra lo guardado.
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
        'verificacion.whatsapp.numero_empresa' => null,
        'verificacion.whatsapp.phone_number_id' => null,
        'verificacion.whatsapp.token' => null,
        'verificacion.whatsapp.app_secret' => null,
        'verificacion.whatsapp.verify_token' => null,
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
        'integraciones.whatsapp_numero' => '',
        'integraciones.whatsapp_phone_number_id' => '',
        'integraciones.whatsapp_token' => '',
        'integraciones.whatsapp_app_secret' => '',
        'integraciones.whatsapp_verify_token' => '',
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
        'integraciones.whatsapp_numero' => '+59170000000',
        'integraciones.whatsapp_app_secret' => 'secreto-app-1111',
    ]))->assertRedirect();

    $this->post('/panel/configuracion/integraciones', ['valores' => ['integraciones.whatsapp_phone_number_id' => '555']])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(valorConfigurado('integraciones.whatsapp_numero'))->toBe('+59170000000')
        ->and(valorConfigurado('integraciones.whatsapp_app_secret'))->toBe('secreto-app-1111')
        ->and(valorConfigurado('integraciones.whatsapp_phone_number_id'))->toBe('555');
});

it('un campo vacío no borra lo guardado; «Eliminar» sí', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_numero' => '+59170000000',
        'integraciones.whatsapp_verify_token' => 'verificar-2222',
    ]))->assertRedirect();
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']]);

    $this->post('/panel/configuracion/integraciones', formularioIntegraciones())->assertRedirect();
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => '']])->assertRedirect();

    expect(valorConfigurado('integraciones.whatsapp_numero'))->toBe('+59170000000')
        ->and(valorConfigurado('integraciones.whatsapp_verify_token'))->toBe('verificar-2222')
        ->and(valorConfigurado('mapas.google_maps_api_key'))->toBe('AIzaLlaveDePrueba1234');

    $this->post('/panel/configuracion/integraciones', [
        ...formularioIntegraciones(),
        'borrar' => ['integraciones.whatsapp_numero' => '1'],
    ])->assertRedirect();

    expect(valorConfigurado('integraciones.whatsapp_numero'))->toBeNull()
        ->and(valorConfigurado('integraciones.whatsapp_verify_token'))->toBe('verificar-2222');
});

it('un número inválido no frena a las demás claves y vuelve con el error a la pestaña', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_numero' => '70000000',
        'integraciones.whatsapp_phone_number_id' => '123456789012345',
        'integraciones.whatsapp_token' => 'EAAG-token-de-prueba-9876',
    ]))->assertRedirect('/panel/configuracion?grupo=integraciones');

    expect(session('errors')?->keys())->toBe(['valores.integraciones.whatsapp_numero']);

    expect(valorConfigurado('integraciones.whatsapp_numero'))->toBeNull()
        ->and(valorConfigurado('integraciones.whatsapp_phone_number_id'))->toBe('123456789012345')
        ->and(valorConfigurado('integraciones.whatsapp_token'))->toBe('EAAG-token-de-prueba-9876')
        ->and(json_encode(session()->getOldInput()))->not->toContain('EAAG');
});

it('acepta el número con espacios o guiones y lo guarda limpio', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_numero' => '+591 700-00000',
    ]))->assertSessionHasNoErrors();

    expect(valorConfigurado('integraciones.whatsapp_numero'))->toBe('+59170000000');
});

it('la pantalla muestra lo guardado: texto libre completo y secretos solo con estado y últimos 4', function () {
    $this->post('/panel/configuracion/integraciones', formularioIntegraciones([
        'integraciones.whatsapp_numero' => '+59170000000',
        'integraciones.whatsapp_token' => 'EAAG-token-de-prueba-9876',
    ]));
    $this->post('/panel/configuracion/mapas', ['valores' => ['mapas.google_maps_api_key' => 'AIzaLlaveDePrueba1234']]);

    $html = pantallaConfiguracion('integraciones');

    expect($html)->toContain('value="+59170000000"')
        ->and($html)->toContain('value="AIzaLlaveDePrueba1234"')
        ->and($html)->toContain(__('configuracion.estado_configurada'))
        ->and($html)->toContain(__('configuracion.estado_termina_en', ['ultimos4' => '9876']))
        ->and($html)->toContain(__('configuracion.estado_sin_configurar'))
        ->and($html)->toContain('name="borrar[integraciones.whatsapp_numero]"')
        ->and($html)->toContain('name="borrar[mapas.google_maps_api_key]"')
        ->and($html)->toContain('data-ag-toggle-password')
        ->and($html)->not->toContain('EAAG-token-de-prueba');
});

it('la pantalla muestra el error de la clave inválida', function () {
    $html = pantallaConfiguracion('integraciones', [
        'valores.integraciones.whatsapp_numero' => __('configuracion.integraciones.numero_invalido'),
    ]);

    expect($html)->toContain(__('configuracion.integraciones.numero_invalido'))
        ->and($html)->toContain(__('configuracion.revisa_campos'));
});
