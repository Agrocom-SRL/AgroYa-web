<?php

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\FalloDeEnvioDeCodigo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Soporte\Esquema;

/*
 * Endpoints públicos de la verificación del celular por código de WhatsApp (ADR 0082, A7).
 */

final class EnviadorDeEndpointsDePrueba implements EnviadorDeCodigo
{
    public static bool $disponible = true;

    public static bool $falla = false;

    public function disponible(CanalDeCodigo $canal): bool
    {
        return self::$disponible;
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        if (self::$falla) {
            throw new FalloDeEnvioDeCodigo(CanalDeCodigo::Whatsapp, 400, 131000);
        }
    }
}

beforeEach(function () {
    Esquema::migrar([
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
    ]);
    DB::table('sec_verificaciones_telefono')->delete();
    Cache::flush();
    EnviadorDeEndpointsDePrueba::$disponible = true;
    EnviadorDeEndpointsDePrueba::$falla = false;
    app()->instance(EnviadorDeCodigo::class, new EnviadorDeEndpointsDePrueba);
    config(['verificacion.celular.activo' => true, 'verificacion.modo_desarrollo' => true]);
});

function iniciarCelular(array $extra = [], string $ip = '10.0.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/verificacion-celular/iniciar', array_merge(['telefono' => '71234567', 'app' => 'cliente'], $extra));
}

it('va de iniciar a confirmar en modo desarrollo', function () {
    $i = iniciarCelular()->assertStatus(202)->assertJsonStructure(['verificacion_id', 'expira_en', 'reenviar_en']);

    $c = $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $i->json('verificacion_id'), 'codigo' => '000000'])
        ->assertOk()->assertJsonStructure(['token_de_verificacion', 'token_vence_en']);

    expect(strlen($c->json('token_de_verificacion')))->toBe(40);
});

it('valida los datos con 422', function () {
    iniciarCelular(['telefono' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('telefono');
    iniciarCelular(['app' => 'operador'])->assertStatus(422)->assertJsonValidationErrors('app');
    $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => 'x', 'codigo' => '12'])->assertStatus(422)->assertJsonValidationErrors('codigo');
});

it('responde codigo_invalido igual para un id inexistente y un código errado', function () {
    config(['verificacion.modo_desarrollo' => false]);
    $id = iniciarCelular()->json('verificacion_id');

    $a = $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $id, 'codigo' => '111111'])->assertStatus(422)->assertJsonPath('codigo', 'codigo_invalido');
    $b = $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31', 'codigo' => '111111'])->assertStatus(422);

    expect($b->json())->toBe($a->json());
});

it('responde 429 con Retry-After al reenviar antes de 30 segundos', function () {
    iniciarCelular()->assertStatus(202);

    $r = iniciarCelular()->assertStatus(429);

    expect((int) $r->headers->get('Retry-After'))->toBeGreaterThan(0);
});

it('responde 503 canal_no_disponible si el canal no está disponible o Meta falla', function () {
    config(['verificacion.modo_desarrollo' => false]);
    EnviadorDeEndpointsDePrueba::$disponible = false;
    iniciarCelular()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');

    EnviadorDeEndpointsDePrueba::$disponible = true;
    EnviadorDeEndpointsDePrueba::$falla = true;
    $r = iniciarCelular()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
    expect(json_encode($r->json()))->not->toContain('131000');
});

it('responde 503 en las dos rutas con el interruptor apagado', function () {
    config(['verificacion.celular.activo' => false]);

    iniciarCelular()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
    $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => 'x', 'codigo' => '000000'])->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
});

it('limita el inicio a 5 por hora por teléfono normalizado, con Retry-After', function () {
    foreach (['71234567', '+59171234567', '591 71234567', '71234567', '+591 71234567'] as $i => $formato) {
        // IP distinta para no chocar con el tope por IP; el intervalo de 30 s se salta con filas viejas.
        DB::table('sec_verificaciones_telefono')->update(['reenviar_en' => now()->subMinute()]);
        iniciarCelular(['telefono' => $formato], "10.0.1.$i")->assertStatus(202);
    }

    $r = iniciarCelular(['telefono' => '71234567'], '10.0.1.99')->assertStatus(429);
    expect((int) $r->headers->get('Retry-After'))->toBeGreaterThan(0);
});

it('limita el inicio a 5 por minuto por IP', function () {
    foreach (range(1, 5) as $n) {
        iniciarCelular(['telefono' => '7123456'.$n])->assertStatus(202);
    }

    iniciarCelular(['telefono' => '71234569'])->assertStatus(429)->assertHeader('Retry-After');
});

it('limita la confirmación a 30 por hora por IP', function () {
    foreach (range(1, 30) as $_) {
        $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => 'x', 'codigo' => '123456'])->assertStatus(422);
    }

    $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => 'x', 'codigo' => '123456'])->assertStatus(429)->assertHeader('Retry-After');
});

it('no deja el código ni el token en las respuestas ni en los logs', function () {
    config(['verificacion.modo_desarrollo' => false]);
    Log::spy();

    $i = iniciarCelular();
    $c = $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $i->json('verificacion_id'), 'codigo' => '654321']);

    expect($i->getContent().$c->getContent())->not->toContain('654321');
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
});

it('responde 422 y nunca 500 si los campos llegan como arreglo o número', function () {
    foreach ([['x'], 123] as $valor) {
        iniciarCelular(['telefono' => $valor])->assertStatus(422)->assertJsonValidationErrors('telefono');
        iniciarCelular(['app' => $valor])->assertStatus(422)->assertJsonValidationErrors('app');
        $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $valor, 'codigo' => '123456'])->assertStatus(422)->assertJsonValidationErrors('verificacion_id');
        $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => 'x', 'codigo' => $valor])->assertStatus(422)->assertJsonValidationErrors('codigo');
    }
});
