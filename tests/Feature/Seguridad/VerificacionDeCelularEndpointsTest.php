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
 * Endpoints públicos de la verificación por código (ADR 0086, A7, 0087 y 0089). El código va solo por correo: un celular o
 * `canal: sms` responden siempre `422 canal_no_disponible`.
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
            throw new FalloDeEnvioDeCodigo(CanalDeCodigo::Correo, 400, 131000);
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

/** El código va solo por correo (ADR 0089). */
const POR_CORREO = ['correo' => 'ana@example.com'];

function iniciarCelular(array $extra = [], string $ip = '10.0.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/verificacion-celular/iniciar', array_merge(['correo' => 'ana@example.com', 'app' => 'cliente'], $extra));
}

it('va de iniciar a confirmar por correo en modo desarrollo', function () {
    $i = iniciarCelular(POR_CORREO)->assertStatus(202)->assertJsonStructure(['verificacion_id', 'expira_en', 'reenviar_en']);

    $c = $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $i->json('verificacion_id'), 'codigo' => '000000'])
        ->assertOk()->assertJsonStructure(['token_de_verificacion', 'token_vence_en']);

    expect(strlen($c->json('token_de_verificacion')))->toBe(40);
});

it('valida los datos con 422', function () {
    iniciarCelular(['correo' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('correo');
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

it('responde siempre 422 canal_no_disponible con un celular o canal sms, sin crear nada (ADR 0089)', function () {
    $esperado = ['message' => __('seguridad.codigos.canal_no_disponible'), 'codigo' => 'canal_no_disponible', 'canal' => 'sms'];
    $casos = [
        ['telefono' => '71234567', 'correo' => null],
        ['telefono' => 'abc', 'correo' => null],
        ['telefono' => '71234567'],
        ['canal' => 'sms'],
        ['telefono' => '71234567', 'app' => 'otra'],
    ];

    foreach ($casos as $n => $cuerpo) {
        iniciarCelular($cuerpo, '10.0.1.'.$n)->assertStatus(422)->assertExactJson($esperado);
    }

    config(['verificacion.celular.activo' => false]);
    iniciarCelular(['telefono' => '71234567'], '10.0.1.9')->assertStatus(422)->assertExactJson($esperado);
    expect(DB::table('sec_verificaciones_telefono')->count())->toBe(0);
});

it('el canje de Firebase se retiró', function () {
    $this->postJson('/api/verificacion-celular/firebase', ['firebase_id_token' => 'x', 'app' => 'cliente'])->assertNotFound();
});

it('limita el inicio a 5 por minuto por IP', function () {
    foreach (range(1, 5) as $n) {
        iniciarCelular(['correo' => "ana{$n}@example.com"])->assertStatus(202);
    }

    iniciarCelular(['correo' => 'ana9@example.com'])->assertStatus(429)->assertHeader('Retry-After');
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
        iniciarCelular(['correo' => $valor])->assertStatus(422)->assertJsonValidationErrors('correo');
        iniciarCelular(['app' => $valor])->assertStatus(422)->assertJsonValidationErrors('app');
        $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $valor, 'codigo' => '123456'])->assertStatus(422)->assertJsonValidationErrors('verificacion_id');
        $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => 'x', 'codigo' => $valor])->assertStatus(422)->assertJsonValidationErrors('codigo');
    }
});

it('inicia y confirma por correo, normalizado y guardado como destino (ADR 0087)', function () {
    $i = iniciarCelular(['correo' => ' Ana@Example.com ', 'canal' => 'correo'])->assertStatus(202);

    $registro = DB::table('sec_verificaciones_telefono')->where('uuid', $i->json('verificacion_id'))->first();
    expect($registro->correo)->toBe('ana@example.com')
        ->and($registro->telefono)->toBeNull()
        ->and($registro->canal)->toBe('correo');

    $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $i->json('verificacion_id'), 'codigo' => '000000'])->assertOk();
});

it('exige el correo y solo acepta el canal correo', function () {
    $casos = [
        [['correo' => null], ['correo']],
        [['correo' => 'no-es-correo'], ['correo']],
        [['canal' => 'whatsapp'], ['canal']],
    ];

    foreach ($casos as $n => [$cuerpo, $errores]) {
        iniciarCelular($cuerpo, '10.2.0.'.$n)->assertStatus(422)->assertJsonValidationErrors($errores);
    }
});

it('responde igual para un correo con cuenta y uno sin cuenta (anti-sondeo)', function () {
    $a = iniciarCelular(['correo' => 'con-cuenta@example.com'], '10.0.0.5')->assertStatus(202)->json();
    $b = iniciarCelular(['correo' => 'sin-cuenta@example.com'], '10.0.0.6')->assertStatus(202)->json();

    expect(array_keys($a))->toBe(array_keys($b));
});

it('limita el inicio a 5 por hora por correo normalizado, con Retry-After', function () {
    foreach (range(1, 5) as $n) {
        $this->travel(31)->seconds();
        iniciarCelular(['correo' => $n % 2 ? 'ANA@example.com' : 'ana@example.com'], '10.1.0.'.$n)->assertStatus(202);
    }

    $this->travel(31)->seconds();
    iniciarCelular(['correo' => 'ana@example.com'], '10.1.0.9')->assertStatus(429)->assertHeader('Retry-After');
});

it('responde 503 canal_no_disponible con canal correo si el correo no está disponible', function () {
    EnviadorDeEndpointsDePrueba::$disponible = false;

    iniciarCelular(['correo' => 'ana@example.com'])->assertStatus(503)
        ->assertJsonPath('codigo', 'canal_no_disponible')->assertJsonPath('canal', 'correo');
});
