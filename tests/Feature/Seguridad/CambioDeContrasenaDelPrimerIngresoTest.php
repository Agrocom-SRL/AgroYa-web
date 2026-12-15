<?php

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Soporte\Esquema;

/*
 * Primer ingreso al panel web (ADR 0083): la cuenta con `contrasena_cambiada_en` NULL cambia su contraseña antes de abrir
 * cualquier otra página del panel; la API de las apps no se ve afectada.
 */

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_usuarios_table', 'hace_opcionales_username_y_password_de_sec_usuarios', 'create_sec_usuario_preferencias_table']);
    DB::table('sec_usuarios')->delete();
    app()->setLocale('es');
    $this->withoutVite();

    Route::middleware(['web', 'auth:interno', 'contrasena.cambiada'])
        ->get('/panel/prueba-primer-ingreso', fn () => 'pagina del panel');
    Route::middleware(['auth:sanctum'])->get('/api/prueba-primer-ingreso', fn () => response()->json(['ok' => true]));
});

it('manda a «Cambia tu contraseña» a la cuenta que no la cambió', function () {
    $usuario = SecUser::factory()->debeCambiarContrasena()->create(['password' => '0000']);

    $this->actingAs($usuario, 'interno')
        ->get('/panel/prueba-primer-ingreso')
        ->assertRedirect(route('panel.cambiar-contrasena'));

    $this->actingAs($usuario, 'interno')
        ->getJson('/panel/prueba-primer-ingreso')
        ->assertStatus(409);
});

it('muestra la pantalla de cambio y deja cerrar sesión', function () {
    $usuario = SecUser::factory()->debeCambiarContrasena()->create(['password' => '0000']);

    $this->actingAs($usuario, 'interno')
        ->get(route('panel.cambiar-contrasena'))
        ->assertOk()
        ->assertSee(__('seguridad.cambiar_contrasena.titulo'));

    $this->actingAs($usuario, 'interno')->postJson(route('logout'))->assertOk();
    expect(auth('interno')->check())->toBeFalse();
});

it('guarda la contraseña nueva, marca la fecha y deja entrar al panel', function () {
    $usuario = SecUser::factory()->debeCambiarContrasena()->create(['password' => '0000']);

    $this->actingAs($usuario, 'interno')
        ->post(route('panel.cambiar-contrasena.store'), [
            'password_actual' => '0000',
            'password' => 'NuevaClave2026',
            'password_confirmation' => 'NuevaClave2026',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('sitio.inicio'));

    $usuario->refresh();
    expect($usuario->contrasena_cambiada_en)->not->toBeNull()
        ->and(Hash::check('NuevaClave2026', (string) $usuario->password))->toBeTrue();

    $this->actingAs($usuario, 'interno')->get('/panel/prueba-primer-ingreso')->assertOk()->assertSee('pagina del panel');
});

it('rechaza una contraseña nueva igual a la actual o a la inicial', function (string $actual, string $nueva) {
    $usuario = SecUser::factory()->debeCambiarContrasena()->create(['password' => $actual]);

    $this->actingAs($usuario, 'interno')
        ->post(route('panel.cambiar-contrasena.store'), [
            'password_actual' => $actual,
            'password' => $nueva,
            'password_confirmation' => $nueva,
        ])
        ->assertSessionHasErrors('password');

    expect($usuario->refresh()->contrasena_cambiada_en)->toBeNull();
})->with([
    'igual a la actual' => ['ClaveDeCarga1', 'ClaveDeCarga1'],
    'la inicial 0000' => ['ClaveDeCarga1', '0000'],
]);

it('rechaza la contraseña actual equivocada', function () {
    $usuario = SecUser::factory()->debeCambiarContrasena()->create(['password' => '0000']);

    $this->actingAs($usuario, 'interno')
        ->post(route('panel.cambiar-contrasena.store'), [
            'password_actual' => 'otra',
            'password' => 'NuevaClave2026',
            'password_confirmation' => 'NuevaClave2026',
        ])
        ->assertSessionHasErrors('password_actual');

    expect($usuario->refresh()->contrasena_cambiada_en)->toBeNull();
});

it('no redirige a la cuenta que ya la cambió', function () {
    $usuario = SecUser::factory()->create();

    $this->actingAs($usuario, 'interno')->get('/panel/prueba-primer-ingreso')->assertOk();
    $this->actingAs($usuario, 'interno')->get(route('panel.cambiar-contrasena'))->assertRedirect(route('sitio.inicio'));
});

it('no afecta a la API de las apps', function () {
    $cuenta = SecUser::factory()->porCelular()->debeCambiarContrasena()->create();

    $this->actingAs($cuenta, 'sanctum')->getJson('/api/prueba-primer-ingreso')->assertOk();
});

it('el grupo del panel lleva el middleware y la API no', function () {
    $panel = Route::getRoutes()->getByName('panel.dashboard');
    $api = collect(Route::getRoutes()->getRoutes())->filter(fn ($ruta) => str_starts_with($ruta->uri(), 'api/'));

    expect($panel?->gatherMiddleware())->toContain('contrasena.cambiada')
        ->and($api->contains(fn ($ruta) => in_array('contrasena.cambiada', $ruta->gatherMiddleware(), true)))->toBeFalse();
});
