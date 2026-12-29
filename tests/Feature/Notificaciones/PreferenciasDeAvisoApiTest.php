<?php

use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;

/*
 * Con token de dispositivo real (ADR 0099, B): el horario de silencio de `/api/preferencias/avisos`, los departamentos donde trabaja
 * el operador en `/api/notificaciones/preferencias` y la ampliación a otros departamentos en la solicitud y en el mercado del proveedor.
 * Mundo: `luis` (proveedor 7, aprobado), `rosa` (cliente) con un terreno en Santa Cruz (07); Cochabamba (03) existe en el catálogo.
 */

const PDA_UUID = '3c1e7f20-5b6a-4d8e-9f10-6a2b8c4d1e55';

beforeEach(function () {
    app()->setLocale('es');
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));

    Esquema::migrar([
        'create_sol_cultivos_table', 'agrega_categoria_a_sol_cultivos',
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_menus_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'crea_sec_contactos_referencia',
        'create_prv_proveedores_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_preferencias_table',
        'create_sol_solicitud_cambios_estado_table',
        ...Esquema::PENALIZACIONES,
        'agrega_republicacion_a_sol_solicitudes_servicio',
    ]);
    Ubicaciones::sembrar();

    foreach (['ntf_preferencias_avisos', 'neg_preferencias', 'neg_ofertas', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_menus', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }
    (new SeguridadSeeder)->run();

    $this->rosa = pdaCuenta('rosa', 'cliente');
    $this->luis = pdaCuenta('luis', 'proveedor');

    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => $this->rosa->id, 'nombre' => 'Rosa Agro', 'telefono' => '70011122', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    $this->terreno = pdaTerreno('07', '0702');

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([
        7 => new DatosProveedor(7, $this->luis->id, 'tercero', 'Proveedor Siete', 'aprobado'),
    ]));
});

afterEach(fn () => Carbon::setTestNow());

function pdaCuenta(string $username, string $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => $rol, 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora]);

    return SecUser::query()->findOrFail($id);
}

function pdaComo(SecUser $cuenta): mixed
{
    return comoDispositivo((string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, PDA_UUID)->tokenPlano);
}

function pdaTerreno(string $departamento, string $provincia): int
{
    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => 1, 'nombre' => "Lote {$departamento}", 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false,
        'geometria' => json_encode(['type' => 'Point', 'coordinates' => [-63.18, -17.78]]),
        'departamento_codigo' => $departamento, 'provincia_codigo' => $provincia, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @param  array<string, mixed>  $cambios */
function pdaSolicitud(int $terreno, string $departamento, string $provincia, array $cambios = []): int
{
    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000', 'cultivo' => 'Soya', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente',
        'precio_ha_propuesto' => '125.0000', 'monto_estimado' => '10000.00', 'estado' => 'abierta', 'publicada_en' => now(),
        'departamento_codigo' => $departamento, 'provincia_codigo' => $provincia, 'created_at' => now(), 'updated_at' => now(),
        ...$cambios,
    ]);
}

// 1. Horario de silencio.

it('devuelve el silencio apagado por defecto, de 22:00 a 06:00 hora de La Paz', function () {
    pdaComo($this->luis)->getJson('/api/preferencias/avisos')->assertOk()
        ->assertJsonPath('silencio', ['activo' => false, 'desde' => '22:00', 'hasta' => '06:00', 'zona' => 'America/La_Paz']);
});

it('guarda el silencio, lo lee y conserva lo que no se envía', function () {
    pdaComo($this->luis)->putJson('/api/preferencias/avisos', ['silencio' => ['activo' => true, 'desde' => '21:30', 'hasta' => '05:45']])->assertOk()
        ->assertJsonPath('silencio.activo', true)->assertJsonPath('silencio.desde', '21:30')->assertJsonPath('silencio.hasta', '05:45');

    pdaComo($this->luis)->getJson('/api/preferencias/avisos')->assertOk()
        ->assertJsonPath('silencio', ['activo' => true, 'desde' => '21:30', 'hasta' => '05:45', 'zona' => 'America/La_Paz']);

    pdaComo($this->luis)->putJson('/api/preferencias/avisos', ['silencio' => ['activo' => false]])->assertOk()
        ->assertJsonPath('silencio.activo', false)->assertJsonPath('silencio.desde', '21:30')->assertJsonPath('silencio.hasta', '05:45');
});

it('rechaza un silencio con desde igual a hasta', function () {
    pdaComo($this->luis)->putJson('/api/preferencias/avisos', ['silencio' => ['activo' => true, 'desde' => '22:00', 'hasta' => '22:00']])
        ->assertUnprocessable()->assertJsonValidationErrors(['silencio.desde']);
});

it('rechaza una hora con formato inválido', function (string $campo, mixed $valor) {
    pdaComo($this->luis)->putJson('/api/preferencias/avisos', ['silencio' => [$campo => $valor]])
        ->assertUnprocessable()->assertJsonValidationErrors(["silencio.{$campo}"]);
})->with([['desde', '25:00'], ['desde', '10pm'], ['hasta', '6:00:00'], ['hasta', 'x']]);

// 2. Departamentos donde trabaja.

it('guarda los departamentos de trabajo y los devuelve', function () {
    pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_trabajo' => ['07', '03', '07']]])->assertOk()
        ->assertJsonPath('preferencias.nuevas_solicitudes.departamentos_trabajo', ['07', '03']);

    pdaComo($this->luis)->getJson('/api/notificaciones/preferencias')->assertOk()
        ->assertJsonPath('preferencias.nuevas_solicitudes.departamentos_trabajo', ['07', '03']);
});

it('rechaza con 422 filtro_invalido un código fuera del catálogo', function (mixed $valor) {
    pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_trabajo' => $valor]])
        ->assertUnprocessable()->assertJsonPath('codigo', 'filtro_invalido');
})->with([[['99']], [['07', '99']], [['7']], [['ab']]]);

it('quita los departamentos de trabajo con null o con una lista vacía', function (mixed $vacio) {
    pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_trabajo' => ['07']]])->assertOk();

    $respuesta = pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_trabajo' => $vacio]])->assertOk();

    expect($respuesta->json('preferencias.nuevas_solicitudes.departamentos_trabajo') ?? [])->toBe([]);
})->with([[null], [[]]]);

it('ya no acepta departamentos_excluidos', function () {
    $respuesta = pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_excluidos' => ['07']]]);

    // El servidor lo rechaza como filtro que no conoce (no lo ignora en silencio).
    $respuesta->assertUnprocessable()->assertJsonPath('codigo', 'filtro_desconocido');
});

// 3. Ampliación a otros departamentos y mercado del proveedor.

it('guarda amplia_a_otros_departamentos al crear la solicitud y por defecto es false', function () {
    $base = [
        'terreno_id' => $this->terreno, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '50', 'producto_indicado' => 'Glifosato',
        'aporta_producto' => 'cliente', 'precio_ha_propuesto' => '120',
    ];

    $con = pdaComo($this->rosa)->postJson('/api/solicitudes', [...$base, 'uuid_cliente' => (string) Str::uuid(), 'amplia_a_otros_departamentos' => true])->assertCreated()
        ->assertJsonPath('solicitud.amplia_a_otros_departamentos', true)->json('solicitud.id');
    $sin = pdaComo($this->rosa)->postJson('/api/solicitudes', [...$base, 'uuid_cliente' => (string) Str::uuid()])->assertCreated()
        ->assertJsonPath('solicitud.amplia_a_otros_departamentos', false)->json('solicitud.id');

    expect((bool) DB::table('sol_solicitudes_servicio')->where('id', $con)->value('amplia_a_otros_departamentos'))->toBeTrue()
        ->and((bool) DB::table('sol_solicitudes_servicio')->where('id', $sin)->value('amplia_a_otros_departamentos'))->toBeFalse();
});

it('marca en_otro_departamento en el listado y el detalle según los departamentos del operador', function () {
    pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_trabajo' => ['07']]])->assertOk();

    $propia = pdaSolicitud($this->terreno, '07', '0702');
    $ampliada = pdaSolicitud(pdaTerreno('03', '0301'), '03', '0301', ['amplia_a_otros_departamentos' => true]);

    $lista = collect(pdaComo($this->luis)->getJson('/api/solicitudes-abiertas')->assertOk()->json('solicitudes'))->keyBy('id');
    expect($lista[$propia]['en_otro_departamento'])->toBeFalse()
        ->and($lista[$ampliada]['en_otro_departamento'])->toBeTrue();

    pdaComo($this->luis)->getJson("/api/solicitudes-abiertas/{$propia}")->assertOk()->assertJsonPath('solicitud.en_otro_departamento', false);
    pdaComo($this->luis)->getJson("/api/solicitudes-abiertas/{$ampliada}")->assertOk()->assertJsonPath('solicitud.en_otro_departamento', true);
});

it('no le llega al operador una solicitud de otro departamento sin ampliar (ADR 0099)', function () {
    pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_trabajo' => ['07']]])->assertOk();
    $ajena = pdaSolicitud(pdaTerreno('03', '0301'), '03', '0301');
    $propia = pdaSolicitud($this->terreno, '07', '0702');
    $ampliada = pdaSolicitud(pdaTerreno('03', '0301'), '03', '0301', ['amplia_a_otros_departamentos' => true]);

    $lista = collect(pdaComo($this->luis)->getJson('/api/solicitudes-abiertas')->assertOk()->json('solicitudes'))->keyBy('id');

    expect($lista->keys()->all())->not->toContain($ajena)->toContain($propia)->toContain($ampliada)
        ->and($lista[$propia]['en_otro_departamento'])->toBeFalse()
        ->and($lista[$ampliada]['en_otro_departamento'])->toBeTrue();

    pdaComo($this->luis)->getJson("/api/solicitudes-abiertas/{$ajena}")->assertNotFound();
});

it('un operador sin departamentos declarados ve todo, sin marca', function () {
    $ajena = pdaSolicitud(pdaTerreno('03', '0301'), '03', '0301');

    $lista = collect(pdaComo($this->luis)->getJson('/api/solicitudes-abiertas')->assertOk()->json('solicitudes'))->keyBy('id');

    expect($lista[$ajena]['en_otro_departamento'])->toBeFalse();
    pdaComo($this->luis)->getJson("/api/solicitudes-abiertas/{$ajena}")->assertOk()->assertJsonPath('solicitud.en_otro_departamento', false);
});

it('sigue viendo una solicitud de otro departamento donde ya tiene una oferta', function () {
    pdaComo($this->luis)->putJson('/api/notificaciones/preferencias', ['nuevas_solicitudes' => ['departamentos_trabajo' => ['07']]])->assertOk();
    $ajena = pdaSolicitud(pdaTerreno('03', '0301'), '03', '0301');

    Schema::disableForeignKeyConstraints();
    DB::table('neg_ofertas')->insert([
        'uuid_cliente' => (string) Str::uuid(), 'solicitud_id' => $ajena, 'proveedor_id' => 7, 'numero' => 1, 'autor' => 'proveedor', 'tipo' => 'oferta',
        'precio_ha' => '120.0000', 'monto_estimado' => '9600.00', 'estado' => 'vigente', 'vence_en' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    Schema::enableForeignKeyConstraints();

    $ids = collect(pdaComo($this->luis)->getJson('/api/solicitudes-abiertas')->assertOk()->json('solicitudes'))->pluck('id')->all();

    expect($ids)->toContain($ajena);
    pdaComo($this->luis)->getJson("/api/solicitudes-abiertas/{$ajena}")->assertOk()->assertJsonPath('solicitud.en_otro_departamento', false);
});
