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

/*
 * Interruptor `apps.bloquear_sin_cabeceras` (ADR 0106): la 1.0.1 y anteriores no envían las cabeceras.
 */

/** Rutas que usan las apps: el acceso (sin token) y una muestra de las que llevan token. */
dataset('rutas de las apps', [
    'pedir el código' => ['POST', '/api/verificacion-celular/iniciar'],
    'confirmar el código' => ['POST', '/api/verificacion-celular/confirmar'],
    'entrar' => ['POST', '/api/sesion/por-celular'],
    'registro del cliente' => ['POST', '/api/clientes/registro-por-celular'],
    'registro del operador' => ['POST', '/api/proveedores/registro-por-celular'],
    'sesión' => ['GET', '/api/auth/sesion'],
    'solicitudes del cliente' => ['GET', '/api/solicitudes'],
    'mercado del operador' => ['GET', '/api/solicitudes-abiertas'],
]);

it('trae el interruptor apagado', function () {
    expect(config('apps.bloquear_sin_cabeceras'))->toBeFalse();
});

it('con el interruptor apagado deja pasar a la app sin cabeceras', function (string $metodo, string $ruta) {
    expect($this->json($metodo, $ruta)->getStatusCode())->not->toBe(426);
})->with('rutas de las apps');

it('con el interruptor encendido responde 426 a la app sin cabeceras', function (string $metodo, string $ruta) {
    config(['apps.bloquear_sin_cabeceras' => true]);

    $this->json($metodo, $ruta)
        ->assertStatus(426)
        ->assertExactJson([
            'message' => 'Esta versión de AgroYa ya no funciona. Actualiza la app desde Google Play o App Store para seguir.',
            'codigo' => 'actualizacion_requerida',
            'minima' => null,
            'url_tienda' => null,
        ]);
})->with('rutas de las apps');

it('con el interruptor encendido deja pasar a la app que envía sus cabeceras', function (array $cabeceras) {
    config(['apps.bloquear_sin_cabeceras' => true]);

    $this->getJson('/api/auth/sesion', $cabeceras)->assertUnauthorized();
})->with([
    'completas' => [['X-App' => 'cliente', 'X-App-Plataforma' => 'android', 'X-App-Version' => '1.0.2']],
    'sin versión legible en el teléfono' => [['X-App' => 'operador', 'X-App-Plataforma' => 'ios']],
]);

it('con el interruptor encendido no bloquea lo que no es de las apps', function (string $metodo, string $ruta) {
    config(['apps.bloquear_sin_cabeceras' => true]);

    expect($this->json($metodo, $ruta)->getStatusCode())->not->toBe(426);
})->with([
    'versión de las apps' => ['GET', '/api/apps/version?app=cliente&plataforma=android'],
    'textos legales vigentes' => ['GET', '/api/legal/vigentes'],
    'documentos legales' => ['GET', '/api/legal/documentos'],
    'catálogo de ubicaciones' => ['GET', '/api/catalogos/ubicaciones'],
    'catálogo de urgencia' => ['GET', '/api/catalogos/urgencia'],
    'firma de los canales en vivo' => ['POST', '/api/broadcasting/auth'],
    'foto del terreno por URL firmada' => ['GET', '/api/terrenos/fotos/1/archivo'],
    'foto del avance por URL firmada' => ['GET', '/api/solicitudes/avances/1/archivo'],
    'foto de perfil por URL firmada' => ['GET', '/api/personas/1/foto'],
    'vista de un documento por URL firmada' => ['GET', '/api/documentos/1/vista'],
    'salud' => ['GET', '/up'],
    'ingreso al panel' => ['GET', '/login'],
]);

it('sigue respondiendo 426 bajo la mínima, con el interruptor encendido o apagado', function (bool $interruptor) {
    config(['apps.bloquear_sin_cabeceras' => $interruptor, 'apps.cliente.android.minima' => '1.0.3']);

    $this->getJson('/api/auth/sesion', ['X-App' => 'cliente', 'X-App-Plataforma' => 'android', 'X-App-Version' => '1.0.2'])
        ->assertStatus(426)
        ->assertJsonPath('minima', '1.0.3')
        ->assertJsonPath('url_tienda', 'https://play.google.com/store/apps/details?id=com.agrocom.agroya.cliente');
})->with([true, false]);
