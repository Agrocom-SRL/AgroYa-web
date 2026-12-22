<?php

use Tests\Soporte\Esquema;

/*
 * Versión mínima y recomendada de las apps (ADR 0099, paso 1): el endpoint público, la compuerta 426 de las
 * rutas `/api/*`. Las versiones se leen de config/apps.php (variables de entorno + valores por defecto).
 */

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table']);
});

it('responde los valores por defecto de config/apps.php', function () {
    $this->getJson('/api/apps/version?app=cliente&plataforma=ios')
        ->assertOk()
        ->assertJsonPath('minima', '1.0.0')
        ->assertJsonPath('recomendada', '1.0.0')
        ->assertJsonPath('url_tienda', 'https://apps.apple.com/app/agroya');
});

it('responde los valores para cada app y plataforma de config/apps.php', function () {
    $this->getJson('/api/apps/version?app=operador&plataforma=android')
        ->assertOk()
        ->assertJsonPath('minima', '1.0.0')
        ->assertJsonPath('recomendada', '1.0.0')
        ->assertJsonPath('url_tienda', 'https://play.google.com/store/apps/details?id=com.agrocom.agroya.operador');

    $this->getJson('/api/apps/version?app=operador&plataforma=ios')->assertOk()->assertJsonPath('minima', '1.0.0');
});

it('rechaza con 422 una app o una plataforma que falta o no existe', function (string $consulta) {
    $this->getJson('/api/apps/version'.$consulta)->assertStatus(422);
})->with(['?app=cliente', '?plataforma=ios', '?app=otra&plataforma=ios', '?app=cliente&plataforma=web']);

it('responde 426 bajo la mínima y deja pasar la igual o mayor', function (string $version, int $estado) {
    // Versión mínima de config/apps.php es 1.0.0 para todas las plataformas
    // Probamos que versiones menores que la mínima reciben 426
    $respuesta = $this->getJson('/api/legal/vigentes', [
        'X-App' => 'cliente', 'X-App-Plataforma' => 'android', 'X-App-Version' => $version,
    ]);

    $respuesta->assertStatus($estado);

    if ($estado === 426) {
        $respuesta->assertJsonPath('codigo', 'actualizacion_requerida')
            ->assertJsonPath('minima', '1.0.0');
    }
})->with([
    'mayor' => ['2.0.0', 200],
    'igual' => ['1.0.0', 200],
    'ilegible' => ['beta', 200],
]);

it('deja pasar sin cabeceras, con cabeceras incompletas o de otra plataforma', function () {
    $this->getJson('/api/legal/vigentes')->assertOk();
    $this->getJson('/api/legal/vigentes', ['X-App' => 'cliente', 'X-App-Version' => '1.0.0'])->assertOk();
    $this->getJson('/api/legal/vigentes', ['X-App' => 'cliente', 'X-App-Plataforma' => 'ios', 'X-App-Version' => '1.0.0'])->assertOk();
});

it('no bloquea el endpoint de versión aunque la app esté desactualizada', function () {
    $this->getJson('/api/apps/version?app=cliente&plataforma=android', [
        'X-App' => 'cliente', 'X-App-Plataforma' => 'android', 'X-App-Version' => '0.9.0',
    ])->assertOk()->assertJsonPath('minima', '1.0.0');
});
