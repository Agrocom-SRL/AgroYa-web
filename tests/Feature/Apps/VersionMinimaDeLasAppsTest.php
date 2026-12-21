<?php

use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;

/*
 * Versión mínima y recomendada de las apps (ADR 0099, paso 1): el endpoint público, la compuerta 426 de las
 * rutas `/api/*` y el guardado desde Panel › Configuración.
 */

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_plt_configuraciones_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table']);
    DB::table('plt_configuraciones')->delete();
});

function guardarVersion(string $clave, string $valor): void
{
    Configuracion::query()->create(['clave' => $clave, 'valor' => $valor, 'grupo' => 'apps', 'es_secreto' => false]);
}

it('responde los valores por defecto', function () {
    $this->getJson('/api/apps/version?app=cliente&plataforma=ios')
        ->assertOk()
        ->assertExactJson([
            'minima' => '1.0.0',
            'recomendada' => '1.0.0',
            'url_tienda' => config('apps.cliente.ios.url_tienda'),
        ]);
});

it('responde los valores guardados en el panel por app y plataforma', function () {
    guardarVersion('apps.operador_android_minima', '2.1.0');
    guardarVersion('apps.operador_android_recomendada', '2.3.0');
    guardarVersion('apps.operador_android_url_tienda', 'https://play.google.com/store/apps/details?id=x');

    $this->getJson('/api/apps/version?app=operador&plataforma=android')
        ->assertOk()
        ->assertExactJson(['minima' => '2.1.0', 'recomendada' => '2.3.0', 'url_tienda' => 'https://play.google.com/store/apps/details?id=x']);

    $this->getJson('/api/apps/version?app=operador&plataforma=ios')->assertOk()->assertJsonPath('minima', '1.0.0');
});

it('rechaza con 422 una app o una plataforma que falta o no existe', function (string $consulta) {
    $this->getJson('/api/apps/version'.$consulta)->assertStatus(422);
})->with(['?app=cliente', '?plataforma=ios', '?app=otra&plataforma=ios', '?app=cliente&plataforma=web']);

it('responde 426 bajo la mínima y deja pasar la igual o mayor', function (string $version, int $estado) {
    guardarVersion('apps.cliente_android_minima', '1.2.0');
    guardarVersion('apps.cliente_android_url_tienda', 'https://tienda.test/cliente');

    $respuesta = $this->getJson('/api/legal/vigentes', [
        'X-App' => 'cliente', 'X-App-Plataforma' => 'android', 'X-App-Version' => $version,
    ]);

    $respuesta->assertStatus($estado);

    if ($estado === 426) {
        $respuesta->assertJsonPath('codigo', 'actualizacion_requerida')
            ->assertJsonPath('minima', '1.2.0')
            ->assertJsonPath('url_tienda', 'https://tienda.test/cliente');
    }
})->with([
    'menor' => ['1.1.9', 426],
    'menor con build' => ['1.0.0+45', 426],
    'igual' => ['1.2.0', 200],
    'igual con build' => ['1.2.0+7', 200],
    'mayor' => ['1.10.0', 200],
    'ilegible' => ['beta', 200],
]);

it('deja pasar sin cabeceras, con cabeceras incompletas o de otra plataforma', function () {
    guardarVersion('apps.cliente_android_minima', '3.0.0');

    $this->getJson('/api/legal/vigentes')->assertOk();
    $this->getJson('/api/legal/vigentes', ['X-App' => 'cliente', 'X-App-Version' => '1.0.0'])->assertOk();
    $this->getJson('/api/legal/vigentes', ['X-App' => 'cliente', 'X-App-Plataforma' => 'ios', 'X-App-Version' => '1.0.0'])->assertOk();
});

it('no bloquea el endpoint de versión aunque la app esté desactualizada', function () {
    guardarVersion('apps.cliente_android_minima', '3.0.0');

    $this->getJson('/api/apps/version?app=cliente&plataforma=android', [
        'X-App' => 'cliente', 'X-App-Plataforma' => 'android', 'X-App-Version' => '1.0.0',
    ])->assertOk()->assertJsonPath('minima', '3.0.0');
});

it('guarda las versiones desde Panel › Configuración y rechaza las mal escritas', function () {
    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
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
            return '/panel';
        }
    });
    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');

    $this->post('/panel/configuracion/apps', ['valores' => [
        'apps.cliente_ios_minima' => '2.0.1',
        'apps.cliente_ios_recomendada' => 'dos',
        'apps.cliente_ios_url_tienda' => 'https://apps.apple.com/app/x',
    ]])->assertRedirect();

    expect(Configuracion::query()->where('clave', 'apps.cliente_ios_minima')->first()?->valor)->toBe('2.0.1')
        ->and(Configuracion::query()->where('clave', 'apps.cliente_ios_recomendada')->exists())->toBeFalse()
        ->and(Configuracion::query()->where('clave', 'apps.cliente_ios_url_tienda')->first()?->grupo)->toBe('apps');

    $this->getJson('/api/apps/version?app=cliente&plataforma=ios')->assertJsonPath('minima', '2.0.1');
});
