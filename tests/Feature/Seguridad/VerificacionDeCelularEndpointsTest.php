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
 * Endpoints públicos de la verificación por código (ADR 0086, A7, y 0087). Con celular, `iniciar` responde `modo: firebase`
 * (ver VerificacionPorFirebaseTest); el código propio, por correo.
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
            throw new FalloDeEnvioDeCodigo(CanalDeCodigo::Sms, 400, 131000);
        }
    }
}

beforeEach(function () {
    Esquema::migrar([
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
    ]);
    DB::table('sec_verificaciones_telefono')->delete();
    Cache::flush();
    EnviadorDeEndpointsDePrueba::$disponible = true;
    EnviadorDeEndpointsDePrueba::$falla = false;
    app()->instance(EnviadorDeCodigo::class, new EnviadorDeEndpointsDePrueba);
    config(['verificacion.celular.activo' => true, 'verificacion.modo_desarrollo' => true]);
});

/** El código propio va solo por correo: el celular se verifica con Firebase (ADR 0087, paso 3). */
const POR_CORREO = ['telefono' => null, 'correo' => 'ana@example.com'];

function iniciarCelular(array $extra = [], string $ip = '10.0.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/verificacion-celular/iniciar', array_merge(['telefono' => '71234567', 'app' => 'cliente'], $extra));
}

it('va de iniciar a confirmar por correo en modo desarrollo', function () {
    $i = iniciarCelular(POR_CORREO)->assertStatus(202)->assertJsonStructure(['verificacion_id', 'expira_en', 'reenviar_en']);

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
    $id = iniciarCelular(POR_CORREO)->json('verificacion_id');

    $a = $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $id, 'codigo' => '111111'])->assertStatus(422)->assertJsonPath('codigo', 'codigo_invalido');
    $b = $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31', 'codigo' => '111111'])->assertStatus(422);

    expect($b->json())->toBe($a->json());
});

it('responde 429 con Retry-After al reenviar antes de 30 segundos', function () {
    iniciarCelular(POR_CORREO)->assertStatus(202);

    $r = iniciarCelular(POR_CORREO)->assertStatus(429);

    expect((int) $r->headers->get('Retry-After'))->toBeGreaterThan(0);
});

it('responde 503 canal_no_disponible si el canal no está disponible o Meta falla', function () {
    config(['verificacion.modo_desarrollo' => false]);
    EnviadorDeEndpointsDePrueba::$disponible = false;
    iniciarCelular(POR_CORREO)->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');

    EnviadorDeEndpointsDePrueba::$disponible = true;
    EnviadorDeEndpointsDePrueba::$falla = true;
    $r = iniciarCelular(POR_CORREO)->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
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

    $i = iniciarCelular(POR_CORREO);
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

it('inicia y confirma por correo, normalizado y guardado como destino (ADR 0087)', function () {
    $i = iniciarCelular(['telefono' => null, 'correo' => ' Ana@Example.com ', 'canal' => 'correo'])->assertStatus(202);

    $registro = DB::table('sec_verificaciones_telefono')->where('uuid', $i->json('verificacion_id'))->first();
    expect($registro->correo)->toBe('ana@example.com')
        ->and($registro->telefono)->toBeNull()
        ->and($registro->canal)->toBe('correo');

    $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $i->json('verificacion_id'), 'codigo' => '000000'])->assertOk();
});

it('exige el celular o el correo, uno solo, y un canal que corresponda al destino', function () {
    $casos = [
        [['telefono' => null], ['telefono', 'correo']],
        [['correo' => 'ana@example.com'], ['telefono']],
        [['canal' => 'correo'], ['canal']],
        [['telefono' => null, 'correo' => 'ana@example.com', 'canal' => 'sms'], ['canal']],
        [['telefono' => null, 'correo' => 'no-es-correo'], ['correo']],
        [['canal' => 'whatsapp'], ['canal']],
    ];

    foreach ($casos as $n => [$cuerpo, $errores]) {
        iniciarCelular($cuerpo, '10.2.0.'.$n)->assertStatus(422)->assertJsonValidationErrors($errores);
    }
});

it('responde igual para un correo con cuenta y uno sin cuenta (anti-sondeo)', function () {
    $a = iniciarCelular(['telefono' => null, 'correo' => 'con-cuenta@example.com'], '10.0.0.5')->assertStatus(202)->json();
    $b = iniciarCelular(['telefono' => null, 'correo' => 'sin-cuenta@example.com'], '10.0.0.6')->assertStatus(202)->json();

    expect(array_keys($a))->toBe(array_keys($b));
});

it('limita el inicio a 5 por hora por correo normalizado, con Retry-After', function () {
    foreach (range(1, 5) as $n) {
        $this->travel(31)->seconds();
        iniciarCelular(['telefono' => null, 'correo' => $n % 2 ? 'ANA@example.com' : 'ana@example.com'], '10.1.0.'.$n)->assertStatus(202);
    }

    $this->travel(31)->seconds();
    iniciarCelular(['telefono' => null, 'correo' => 'ana@example.com'], '10.1.0.9')->assertStatus(429)->assertHeader('Retry-After');
});

it('responde 503 canal_no_disponible con canal correo si el correo no está disponible', function () {
    EnviadorDeEndpointsDePrueba::$disponible = false;

    iniciarCelular(['telefono' => null, 'correo' => 'ana@example.com'])->assertStatus(503)
        ->assertJsonPath('codigo', 'canal_no_disponible')->assertJsonPath('canal', 'correo');
});
