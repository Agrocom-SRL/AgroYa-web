<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * Verificación del teléfono por WhatsApp «a la inversa» (ADR 0071): inicio, webhook de Meta (firma, remitente, código vencido,
 * idempotencia, respuesta saliente), sondeo con token de un solo uso, registro con y sin token, login por teléfono verificado
 * y verificación de la cuenta que ya existe. Meta se simula con `Http::fake`.
 */

const SECRETO_WA = 'secreto-de-prueba';
const UUID_WA = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    RateLimiter::clear('verificacion-telefono');
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
    config([
        'verificacion.whatsapp.numero_empresa' => '+591 77316593',
        'verificacion.whatsapp.app_secret' => SECRETO_WA,
        'verificacion.whatsapp.verify_token' => 'token-de-verificacion',
        'verificacion.whatsapp.phone_number_id' => '1234567890',
        'verificacion.whatsapp.token' => 'token-de-meta',
        'verificacion.telefono_obligatoria_en_registro' => false,
    ]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_sec_eliminaciones_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_verificaciones_telefono_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_verificaciones_telefono', 'sec_tokens_dispositivo', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @return array<string, mixed> */
function iniciarWa(string $telefono = '70012345'): array
{
    return test()->postJson('/api/registro/telefono', ['telefono' => $telefono])->assertCreated()->json();
}

/** Lo que Meta enviaría al webhook, firmado con el secreto de la app. */
function mensajeWa(string $de, string $texto, string $id = 'wamid.1', string $tipo = 'text', ?string $secreto = SECRETO_WA): TestResponse
{
    $cuerpo = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [['id' => $id, 'from' => $de, 'type' => $tipo, 'text' => ['body' => $texto]]]]]]]]], JSON_THROW_ON_ERROR);
    $cabeceras = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

    if ($secreto !== null) {
        $cabeceras['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $cuerpo, $secreto);
    }

    return test()->call('POST', '/api/webhooks/whatsapp', [], [], [], $cabeceras, $cuerpo);
}

/** @return array{estado: string, token_de_verificacion: ?string} */
function sondearWa(string $id): array
{
    return test()->getJson("/api/registro/telefono/{$id}")->assertOk()->json();
}

/** Verifica un teléfono de punta a punta y devuelve el token de verificación. */
function verificarWa(string $telefono = '70012345', string $de = '59170012345'): string
{
    $inicio = iniciarWa($telefono);
    mensajeWa($de, $inicio['texto'], 'wamid.'.uniqid())->assertOk();

    return (string) sondearWa($inicio['verificacion_id'])['token_de_verificacion'];
}

/** @param  array<string, mixed>  $cambios */
function altaCliente(string $username, string $telefono, array $cambios = []): TestResponse
{
    return test()->postJson('/api/clientes/registro', [...Autorregistro::campos("{$username}@correo.test"), 'tipo' => 'persona', 'nombre' => 'Luis Antelo', 'username' => $username, 'password' => 'abcd', 'telefono' => $telefono, ...$cambios]);
}

// --- Inicio --------------------------------------------------------------------------------------

it('inicia la verificación con código, texto, enlace de WhatsApp y el número de la empresa que entrega el servidor', function () {
    $inicio = iniciarWa('+591 70012345');

    expect($inicio['codigo'])->toMatch('/^\d{6}$/')
        ->and($inicio['texto'])->toContain($inicio['codigo'])
        ->and($inicio['numero_empresa'])->toBe('+59177316593')
        ->and($inicio['enlace_whatsapp'])->toBe('https://wa.me/59177316593?text='.rawurlencode($inicio['texto']))
        ->and($inicio['verificacion_id'])->toBeString()
        ->and($inicio['expira_en'])->toBeString();

    $fila = DB::table('sec_verificaciones_telefono')->first();
    expect($fila->telefono)->toBe('+59170012345')
        ->and($fila->codigo_hash)->not->toContain($inicio['codigo'])
        ->and($fila->usuario_id)->toBeNull();
});

it('responde 503 canal_no_disponible si el número de la empresa no está configurado', function () {
    config(['verificacion.whatsapp.numero_empresa' => '']);

    $this->postJson('/api/registro/telefono', ['telefono' => '70012345'])->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
});

it('rechaza un teléfono inválido', function () {
    $this->postJson('/api/registro/telefono', ['telefono' => 'hola'])->assertStatus(422)->assertJsonValidationErrors(['telefono']);
    $this->postJson('/api/registro/telefono', [])->assertStatus(422);
});

it('responde igual haya o no una cuenta con ese teléfono (no sirve para sondear cuentas)', function () {
    altaCliente('luis.uno', '70012345')->assertCreated();

    $existe = iniciarWa('70012345');
    $noExiste = iniciarWa('70099999');

    expect(array_keys($existe))->toBe(array_keys($noExiste))
        ->and(strlen($existe['codigo']))->toBe(strlen($noExiste['codigo']));
});

it('limita el inicio por teléfono y por IP sin revelar nada', function () {
    foreach (range(1, 5) as $_) {
        $this->postJson('/api/registro/telefono', ['telefono' => '70012345'])->assertCreated();
    }
    $this->postJson('/api/registro/telefono', ['telefono' => '70012345'])->assertStatus(429)->assertHeader('Retry-After');

    RateLimiter::clear('verificacion-telefono');
    Cache::flush();
    foreach (range(1, 5) as $n) {
        $this->postJson('/api/registro/telefono', ['telefono' => '7001000'.$n])->assertCreated();
    }
    $this->postJson('/api/registro/telefono', ['telefono' => '70010009'])->assertStatus(429);
});

it('pedir otra verificación para el mismo teléfono anula la anterior', function () {
    $primera = iniciarWa();
    $segunda = iniciarWa();

    mensajeWa('59170012345', $primera['texto'], 'wamid.a')->assertOk();

    expect(sondearWa($primera['verificacion_id'])['estado'])->toBe('vencida')
        ->and(sondearWa($segunda['verificacion_id'])['estado'])->toBe('pendiente');
});

// --- Webhook -------------------------------------------------------------------------------------

it('verifica el webhook con el verify token y rechaza otro', function () {
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=token-de-verificacion&hub.challenge=1158201444')
        ->assertOk()->assertSee('1158201444', false);
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=otro&hub.challenge=1')->assertForbidden();
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.challenge=1')->assertForbidden();

    config(['verificacion.whatsapp.verify_token' => '']);
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
});

it('rechaza un POST sin firma, con firma inválida o sin secreto configurado', function () {
    $inicio = iniciarWa();

    mensajeWa('59170012345', $inicio['texto'], 'wamid.1', 'text', null)->assertForbidden();
    mensajeWa('59170012345', $inicio['texto'], 'wamid.2', 'text', 'otro-secreto')->assertForbidden();
    config(['verificacion.whatsapp.app_secret' => '']);
    mensajeWa('59170012345', $inicio['texto'], 'wamid.3', 'text', '')->assertForbidden();

    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('pendiente');
    Http::assertNothingSent();
});

it('verifica cuando el mensaje viene del número declarado y responde por la Graph API', function () {
    $inicio = iniciarWa();

    mensajeWa('59170012345', $inicio['texto'])->assertOk();

    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('verificada');
    Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
        && $request->hasHeader('Authorization', 'Bearer token-de-meta')
        && $request['to'] === '59170012345'
        && $request['text']['body'] === 'Tu número quedó verificado. Vuelve a la app AgroYa.');
});

it('no verifica si el mensaje viene de otro número y le avisa', function () {
    $inicio = iniciarWa('70012345');

    mensajeWa('59170099999', $inicio['texto'])->assertOk();

    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('pendiente');
    Http::assertSent(fn ($request) => $request['to'] === '59170099999' && str_contains($request['text']['body'], 'otro número'));
});

it('no verifica un código vencido y responde que venció', function () {
    $inicio = iniciarWa();
    DB::table('sec_verificaciones_telefono')->update(['vence_en' => now()->subMinute()]);

    mensajeWa('59170012345', $inicio['texto'])->assertOk();

    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('vencida');
    Http::assertSent(fn ($request) => str_contains($request['text']['body'], 'venció'));
});

it('un código desconocido responde que no es válido y un mensaje sin código no hace nada', function () {
    iniciarWa();

    mensajeWa('59170012345', 'Hola, ¿qué tal?', 'wamid.x')->assertOk();
    Http::assertNothingSent();

    mensajeWa('59170012345', 'mi código es 000001', 'wamid.y')->assertOk();
    Http::assertSentCount(1);
});

it('es idempotente por id de mensaje: Meta reintenta y no se responde dos veces', function () {
    $inicio = iniciarWa();

    mensajeWa('59170012345', $inicio['texto'], 'wamid.repetido')->assertOk();
    mensajeWa('59170012345', $inicio['texto'], 'wamid.repetido')->assertOk();

    Http::assertSentCount(1);
});

it('si responder por WhatsApp falla, la verificación queda hecha', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'x'], 500)]);
    $inicio = iniciarWa();

    mensajeWa('59170012345', $inicio['texto'])->assertOk();

    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('verificada');
});

it('sin credenciales para responder no envía nada pero verifica', function () {
    config(['verificacion.whatsapp.token' => '', 'verificacion.whatsapp.phone_number_id' => '']);
    $inicio = iniciarWa();

    mensajeWa('59170012345', $inicio['texto'])->assertOk();

    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('verificada');
    Http::assertNothingSent();
});

it('ignora los mensajes que no son de texto y limita los mensajes por remitente', function () {
    $inicio = iniciarWa();
    mensajeWa('59170012345', $inicio['texto'], 'wamid.img', 'image')->assertOk();
    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('pendiente');

    foreach (range(1, 12) as $n) {
        mensajeWa('59170055555', 'código 11111'.($n % 10), 'wamid.spam'.$n)->assertOk();
    }
    Http::assertSentCount(10);
});

it('el simulador artisan verifica sin Meta solo en local o testing', function () {
    $inicio = iniciarWa();

    $this->artisan('seguridad:simular-whatsapp', ['telefono' => '+59170012345', 'codigo' => $inicio['codigo']])->assertSuccessful();
    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('verificada');

    config(['app.env' => 'production']);
    $this->artisan('seguridad:simular-whatsapp', ['telefono' => '+59170012345', 'codigo' => '123456'])->assertFailed();
});

// --- Sondeo y token ------------------------------------------------------------------------------

it('el token de verificación se entrega una sola vez', function () {
    $inicio = iniciarWa();
    expect(sondearWa($inicio['verificacion_id']))->toMatchArray(['estado' => 'pendiente', 'token_de_verificacion' => null]);

    mensajeWa('59170012345', $inicio['texto'])->assertOk();

    $primera = sondearWa($inicio['verificacion_id']);
    $segunda = sondearWa($inicio['verificacion_id']);

    expect($primera['estado'])->toBe('verificada')
        ->and($primera['token_de_verificacion'])->toBeString()->not->toBeEmpty()
        ->and($segunda['estado'])->toBe('verificada')
        ->and($segunda['token_de_verificacion'])->toBeNull()
        ->and(DB::table('sec_verificaciones_telefono')->value('token_hash'))->not->toContain($primera['token_de_verificacion']);
});

it('una verificación inexistente responde 404 y el sondeo tiene límite', function () {
    $this->getJson('/api/registro/telefono/'.UUID_WA)->assertNotFound();
    $this->getJson('/api/registro/telefono/no-es-uuid')->assertNotFound();

    $inicio = iniciarWa();
    foreach (range(1, 40) as $_) {
        $this->getJson("/api/registro/telefono/{$inicio['verificacion_id']}")->assertOk();
    }
    $this->getJson("/api/registro/telefono/{$inicio['verificacion_id']}")->assertStatus(429);
});

it('un token vencido ya no sirve y el sondeo lo informa como vencida', function () {
    $inicio = iniciarWa();
    mensajeWa('59170012345', $inicio['texto'])->assertOk();
    $token = sondearWa($inicio['verificacion_id'])['token_de_verificacion'];
    DB::table('sec_verificaciones_telefono')->update(['token_vence_en' => now()->subMinute()]);

    expect(sondearWa($inicio['verificacion_id'])['estado'])->toBe('vencida');
    altaCliente('luis.uno', '70012345', ['token_de_verificacion' => $token])->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
});

// --- Registro con token --------------------------------------------------------------------------

it('registra al cliente con token: el teléfono sale del token y la cuenta nace verificada', function () {
    $token = verificarWa('70012345');

    // El teléfono del cuerpo se ignora: manda el del token.
    altaCliente('luis.uno', '70077777', ['token_de_verificacion' => $token])->assertCreated();

    $cuenta = DB::table('sec_usuarios')->where('username', 'luis.uno')->first();
    expect($cuenta->telefono)->toBe('+59170012345')->and($cuenta->telefono_verificado_en)->not->toBeNull();
});

it('registra al proveedor con token y la cuenta nace verificada', function () {
    $token = verificarWa('70012345');

    $this->postJson('/api/proveedores/registro', [
        ...Autorregistro::campos('prov@correo.test'),
        'tipo' => 'independiente', 'nombre' => 'Carlos Mamani', 'username' => 'carlos.mamani', 'password' => 'abcd', 'telefono' => '70012345',
        'razon_social' => 'Carlos Mamani', 'documento_fiscal' => '1234567', 'nombres' => 'Carlos', 'apellidos' => 'Mamani',
        'documento_identidad' => '1234567', 'fecha_nacimiento' => '1990-01-01', 'token_de_verificacion' => $token,
    ])->assertCreated();

    expect(DB::table('sec_usuarios')->where('username', 'carlos.mamani')->value('telefono_verificado_en'))->not->toBeNull();
});

it('el token sirve una sola vez', function () {
    $token = verificarWa('70012345');

    altaCliente('luis.uno', '70012345', ['token_de_verificacion' => $token])->assertCreated();
    altaCliente('luis.dos', '70012345', ['token_de_verificacion' => $token])->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
});

it('un token inventado se rechaza y no gasta nada', function () {
    altaCliente('luis.uno', '70012345', ['token_de_verificacion' => 'inventado'])->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');

    expect(DB::table('sec_usuarios')->count())->toBe(0);
});

it('un registro que falla por un dato repetido no gasta el token', function () {
    altaCliente('luis.uno', '70012345')->assertCreated();
    $token = verificarWa('70099999', '59170099999');

    altaCliente('luis.uno', '70099999', ['token_de_verificacion' => $token])->assertStatus(422);
    altaCliente('luis.dos', '70099999', ['token_de_verificacion' => $token])->assertCreated();
});

it('sin token crea la cuenta sin verificar mientras la bandera esté apagada', function () {
    altaCliente('luis.uno', '70012345')->assertCreated();

    expect(DB::table('sec_usuarios')->where('username', 'luis.uno')->value('telefono_verificado_en'))->toBeNull();
});

it('sin token responde 422 verificacion_de_telefono_requerida con la bandera encendida', function () {
    config(['verificacion.telefono_obligatoria_en_registro' => true]);

    altaCliente('luis.uno', '70012345')->assertStatus(422)->assertJsonPath('codigo', 'verificacion_de_telefono_requerida');
    expect(DB::table('sec_usuarios')->count())->toBe(0);

    altaCliente('luis.uno', '70012345', ['token_de_verificacion' => verificarWa('70012345')])->assertCreated();
});

// --- Login por teléfono --------------------------------------------------------------------------

it('el login acepta el teléfono solo si está verificado', function () {
    altaCliente('luis.uno', '70012345')->assertCreated();
    $entrar = fn (string $id) => $this->postJson('/api/auth/token', ['username' => $id, 'password' => 'abcd', 'uuid_dispositivo' => UUID_WA, 'app' => 'cliente']);

    $entrar('70012345')->assertStatus(422);
    $entrar('luis.uno')->assertCreated();

    DB::table('sec_usuarios')->update(['telefono_verificado_en' => now()]);
    $entrar('+591 700-12345')->assertCreated()->assertJsonPath('usuario.telefono_verificado', true);
});

// --- Cuenta existente ----------------------------------------------------------------------------

it('verifica el teléfono de una cuenta que ya existe sin token y la marca verificada', function () {
    altaCliente('luis.uno', '70012345')->assertCreated();
    $token = $this->postJson('/api/auth/token', ['username' => 'luis.uno', 'password' => 'abcd', 'uuid_dispositivo' => UUID_WA, 'app' => 'cliente'])->json('token');

    $inicio = comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/whatsapp')->assertCreated()->json();
    comoDispositivo($token)->getJson("/api/cuenta/telefono/verificacion/whatsapp/{$inicio['verificacion_id']}")->assertOk()->assertJsonPath('estado', 'pendiente');

    mensajeWa('59170099999', $inicio['texto'], 'wamid.otro')->assertOk();
    expect(DB::table('sec_usuarios')->value('telefono_verificado_en'))->toBeNull();

    mensajeWa('59170012345', $inicio['texto'], 'wamid.propio')->assertOk();
    comoDispositivo($token)->getJson("/api/cuenta/telefono/verificacion/whatsapp/{$inicio['verificacion_id']}")
        ->assertOk()->assertJsonPath('estado', 'verificada')->assertJsonPath('token_de_verificacion', null);
    expect(DB::table('sec_usuarios')->value('telefono_verificado_en'))->not->toBeNull();

    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/whatsapp')->assertStatus(409)->assertJsonPath('codigo', 'telefono_ya_verificado');
});

it('una cuenta no puede sondear la verificación de otra ni la del registro', function () {
    altaCliente('luis.uno', '70012345')->assertCreated();
    $token = $this->postJson('/api/auth/token', ['username' => 'luis.uno', 'password' => 'abcd', 'uuid_dispositivo' => UUID_WA, 'app' => 'cliente'])->json('token');
    $delRegistro = iniciarWa('70088888');

    comoDispositivo($token)->getJson("/api/cuenta/telefono/verificacion/whatsapp/{$delRegistro['verificacion_id']}")->assertNotFound();
});

it('la verificación de la cuenta exige sesión', function () {
    $this->getJson('/api/cuenta/telefono/verificacion/whatsapp/'.UUID_WA)->assertUnauthorized();
    $this->postJson('/api/cuenta/telefono/verificacion/whatsapp')->assertUnauthorized();
});

// --- Limpieza ------------------------------------------------------------------------------------

it('la limpieza borra el teléfono y los hashes de las verificaciones vencidas hace más de un día', function () {
    iniciarWa('70012345');
    $vieja = iniciarWa('70099999');
    DB::table('sec_verificaciones_telefono')->where('uuid', $vieja['verificacion_id'])->update(['vence_en' => now()->subDays(2)]);

    $this->artisan('cuentas:limpiar-verificaciones-telefono')->assertSuccessful();

    $limpia = DB::table('sec_verificaciones_telefono')->where('uuid', $vieja['verificacion_id'])->first();
    expect($limpia->telefono)->toBeNull()->and($limpia->codigo_hash)->toBe('')->and($limpia->deleted_at)->not->toBeNull()
        ->and(DB::table('sec_verificaciones_telefono')->whereNull('deleted_at')->count())->toBe(1);
});
