<?php

use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\VerificadorDeTokenDeFirebase;
use App\Dominios\Seguridad\Infraestructura\Firebase\VerificadorDeTokenDeFirebaseConGoogle;
use App\Dominios\Seguridad\Infraestructura\Firebase\VerificadorDeTokenDeFirebaseFalso;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Soporte\Esquema;

/*
 * SMS por Firebase Phone Auth (ADR 0087, enmienda del paso 3): `iniciar` con celular responde `modo: firebase` y el canje
 * del ID token entrega el mismo token de verificación que `confirmar`. Las claves de Google se reemplazan por un
 * certificado de prueba servido con `Http::fake`.
 */

/** @return array{0: string, 1: string} clave privada PEM y certificado X.509 PEM. */
function clavesDePruebaDeFirebase(): array
{
    static $par = null;

    if ($par === null) {
        $privada = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'securetoken.prueba'], $privada);
        $cert = openssl_csr_sign($csr, null, $privada, 1);
        openssl_pkey_export($privada, $pem);
        openssl_x509_export($cert, $certPem);
        $par = [$pem, $certPem];
    }

    return $par;
}

/** @param  array<string, mixed>  $cambios */
function tokenDeFirebase(array $cambios = [], ?string $clavePrivada = null, string $kid = 'kid-1'): string
{
    $ahora = time();
    $datos = array_merge([
        'iss' => 'https://securetoken.google.com/agroya-b37c8',
        'aud' => 'agroya-b37c8',
        'auth_time' => $ahora - 30,
        'iat' => $ahora - 30,
        'exp' => $ahora + 3600,
        'sub' => 'uid-123',
        'phone_number' => '+59171234567',
        'firebase' => ['sign_in_provider' => 'phone', 'identities' => ['phone' => ['+59171234567']]],
    ], $cambios);

    return JWT::encode(array_filter($datos, fn ($v) => $v !== null), $clavePrivada ?? clavesDePruebaDeFirebase()[0], 'RS256', $kid);
}

function canjear(string $token, string $ip = '10.9.0.1', string $app = 'cliente')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/verificacion-celular/firebase', ['firebase_id_token' => $token, 'app' => $app]);
}

beforeEach(function () {
    Esquema::migrar([
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
    ]);
    DB::table('sec_verificaciones_telefono')->delete();
    Cache::flush();
    config(['verificacion.celular.activo' => true, 'verificacion.firebase.proyecto' => 'agroya-b37c8', 'verificacion.firebase.verificador_falso' => false]);
    Http::fake([VerificadorDeTokenDeFirebaseConGoogle::URL_CLAVES => Http::response(['kid-1' => clavesDePruebaDeFirebase()[1]], 200, ['Cache-Control' => 'public, max-age=20000'])]);
});

it('iniciar con celular responde modo firebase, sin verificación ni envío, igual para cualquier número', function () {
    $a = $this->postJson('/api/verificacion-celular/iniciar', ['telefono' => '71234567', 'app' => 'cliente'])->assertStatus(202);
    $b = $this->postJson('/api/verificacion-celular/iniciar', ['telefono' => '76543210', 'canal' => 'sms', 'app' => 'proveedor'])->assertStatus(202);

    expect($a->json())->toBe(['modo' => 'firebase'])->and($b->json())->toBe($a->json())
        ->and(DB::table('sec_verificaciones_telefono')->count())->toBe(0);
    $this->postJson('/api/verificacion-celular/iniciar', ['telefono' => 'abc', 'app' => 'cliente'])->assertStatus(422)->assertJsonValidationErrors('telefono');
});

it('canjea un ID token válido por el token de verificación atado al celular y a la app', function () {
    $r = canjear(tokenDeFirebase())->assertOk()->assertJsonStructure(['token_de_verificacion', 'token_vence_en']);

    $fila = DB::table('sec_verificaciones_telefono')->first();
    expect($fila->telefono)->toBe('+59171234567')->and($fila->app)->toBe('cliente')->and($fila->canal)->toBe('sms')
        ->and($fila->verificada_en)->not->toBeNull()
        ->and((new TokensDeVerificacionDeTelefono)->telefonoDelToken($r->json('token_de_verificacion')))->toBe('+59171234567');

    Http::assertSentCount(1);
    canjear(tokenDeFirebase(), '10.9.0.2')->assertOk();
    Http::assertSentCount(1); // claves cacheadas
});

it('rechaza con 422 firebase_token_invalido cada falla del token', function (array $cambios) {
    canjear(tokenDeFirebase($cambios))->assertStatus(422)->assertJsonPath('codigo', 'firebase_token_invalido');
    expect(DB::table('sec_verificaciones_telefono')->count())->toBe(0);
})->with([
    'aud ajeno' => [['aud' => 'otro-proyecto']],
    'iss ajeno' => [['iss' => 'https://securetoken.google.com/otro-proyecto']],
    'vencido' => [['exp' => time() - 3600, 'iat' => time() - 7200, 'auth_time' => time() - 7200]],
    'auth_time viejo' => [['auth_time' => time() - 3600]],
    'sin teléfono' => [['phone_number' => null]],
    'proveedor distinto de phone' => [['firebase' => ['sign_in_provider' => 'password']]],
    'sub vacío' => [['sub' => '']],
]);

it('rechaza una firma de otra clave, un kid desconocido y basura', function () {
    $otra = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($otra, $pemOtra);

    canjear(tokenDeFirebase([], $pemOtra))->assertStatus(422)->assertJsonPath('codigo', 'firebase_token_invalido');
    canjear(tokenDeFirebase([], null, 'kid-desconocido'), '10.9.0.3')->assertStatus(422)->assertJsonPath('codigo', 'firebase_token_invalido');
    canjear('no.es.jwt', '10.9.0.4')->assertStatus(422)->assertJsonPath('codigo', 'firebase_token_invalido');
});

it('responde 503 si no se pueden leer las claves de Google', function () {
    Http::swap(new Factory);
    Http::fake([VerificadorDeTokenDeFirebaseConGoogle::URL_CLAVES => Http::response('error', 500)]);

    canjear(tokenDeFirebase())->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
});

it('responde 503 con el acceso por celular apagado y 422 con datos inválidos', function () {
    $this->postJson('/api/verificacion-celular/firebase', ['app' => 'operador'])->assertStatus(422)->assertJsonValidationErrors(['firebase_id_token', 'app']);
    config(['verificacion.celular.activo' => false]);
    canjear(tokenDeFirebase())->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
});

it('limita el canje a 5 por hora por celular', function () {
    foreach (range(1, 5) as $i) {
        canjear(tokenDeFirebase(), "10.9.1.$i")->assertOk();
    }

    canjear(tokenDeFirebase(), '10.9.1.99')->assertStatus(429)->assertHeader('Retry-After');
});

it('limita el canje a 5 por minuto por IP', function () {
    foreach (range(1, 5) as $i) {
        canjear('basura-'.$i)->assertStatus(422);
    }

    canjear('basura-6')->assertStatus(429)->assertHeader('Retry-After');
});

it('el verificador falso acepta prueba:+591... solo en local o testing', function () {
    config(['verificacion.firebase.verificador_falso' => true]);
    expect(app(VerificadorDeTokenDeFirebase::class))->toBeInstanceOf(VerificadorDeTokenDeFirebaseFalso::class);
    canjear('prueba:+59170000001')->assertOk();
    canjear('prueba:70000001', '10.9.2.1')->assertStatus(422);

    app()->detectEnvironment(fn () => 'production');
    expect(app(VerificadorDeTokenDeFirebase::class))->toBeInstanceOf(VerificadorDeTokenDeFirebaseConGoogle::class);
    app()->detectEnvironment(fn () => 'testing');
});
