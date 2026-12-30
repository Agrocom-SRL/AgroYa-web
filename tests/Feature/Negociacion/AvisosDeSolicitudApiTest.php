<?php

use App\Dominios\Negociacion\Dominio\ResultadoDeAviso;
use App\Dominios\Negociacion\Infraestructura\Eloquent\AvisoDeSolicitud;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;

/*
 * Endpoints del registro de avisos (ADR 0099, B) con token de dispositivo real: acusar entrega y visto, y «Omitir».
 * Mundo: `luis` (proveedor 7) y `mario` (proveedor 8) recibieron el aviso de la solicitud 31; `rosa` es cliente.
 */

const AVA_UUID = '7a2d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f77';

beforeEach(function () {
    app()->setLocale('es');
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));

    Esquema::migrar([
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
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_prv_proveedores_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
    ]);

    foreach (['neg_solicitud_avisos', 'neg_ofertas', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_menus', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }
    (new SeguridadSeeder)->run();

    $this->rosa = avaCuenta('rosa', 'cliente');
    $this->luis = avaCuenta('luis', 'proveedor');
    $this->mario = avaCuenta('mario', 'proveedor');

    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => $this->rosa->id, 'nombre' => 'Rosa Agro', 'telefono' => '70011122', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sol_terrenos')->insert(['id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote Norte', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sol_solicitudes_servicio')->insert([
        'id' => 31, 'uuid_cliente' => '00000000-0000-4000-8000-000000000031', 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '100.0000', 'producto_indicado' => 'Glifosato', 'estado' => 'abierta',
        'precio_ha_propuesto' => '120.0000', 'monto_estimado' => '12000.00', 'created_at' => now(), 'updated_at' => now(),
    ]);

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([
        7 => new DatosProveedor(7, $this->luis->id, 'tercero', 'Proveedor Siete', 'aprobado'),
        8 => new DatosProveedor(8, $this->mario->id, 'tercero', 'Proveedor Ocho', 'aprobado'),
    ]));

    // Solo luis recibió el aviso; mario no.
    AvisoDeSolicitud::query()->create(['solicitud_id' => 31, 'proveedor_id' => 7, 'usuario_id' => $this->luis->id, 'ciclo' => 1, 'paso' => 1, 'avisado_en' => now(), 'resultado' => ResultadoDeAviso::Pendiente]);
});

afterEach(fn () => Carbon::setTestNow());

function avaCuenta(string $username, string $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => $rol, 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora]);

    return SecUser::query()->findOrFail($id);
}

function avaToken(SecUser $cuenta): string
{
    return (string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, AVA_UUID)->tokenPlano;
}

it('rechaza sin token los tres endpoints del aviso', function (string $accion) {
    test()->postJson("/api/solicitudes/31/aviso/{$accion}")->assertUnauthorized();
})->with(['entregado', 'visto', 'omitir']);

it('acusa la entrega y el visto solo la primera vez y responde el aviso', function () {
    $token = avaToken($this->luis);

    $primera = comoDispositivo($token)->postJson('/api/solicitudes/31/aviso/entregado')->assertOk()
        ->assertJsonPath('aviso.solicitud_id', 31)->assertJsonPath('aviso.resultado', 'pendiente')->assertJsonPath('aviso.visto_en', null)->json('aviso');
    expect($primera['entregado_en'])->not->toBeNull();

    Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00'));
    $otra = comoDispositivo($token)->postJson('/api/solicitudes/31/aviso/entregado')->assertOk()->json('aviso');
    expect($otra['entregado_en'])->toBe($primera['entregado_en']);

    $visto = comoDispositivo($token)->postJson('/api/solicitudes/31/aviso/visto')->assertOk()->json('aviso');
    Carbon::setTestNow(Carbon::parse('2026-12-10 11:00:00'));
    $repetido = comoDispositivo($token)->postJson('/api/solicitudes/31/aviso/visto')->assertOk()->json('aviso');
    expect($visto['visto_en'])->not->toBeNull()->and($repetido['visto_en'])->toBe($visto['visto_en'])->and($repetido['resultado'])->toBe('pendiente');
});

it('omite el aviso, lo repite sin cambiar la fecha y no deja omitir tras ofertar', function () {
    $token = avaToken($this->luis);

    $omitido = comoDispositivo($token)->postJson('/api/solicitudes/31/aviso/omitir')->assertOk()->assertJsonPath('aviso.resultado', 'omitio')->json('aviso');
    expect($omitido['respondido_en'])->not->toBeNull();

    Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00'));
    comoDispositivo($token)->postJson('/api/solicitudes/31/aviso/omitir')->assertOk()->assertJsonPath('aviso.respondido_en', $omitido['respondido_en']);

    AvisoDeSolicitud::query()->where('usuario_id', $this->luis->id)->update(['resultado' => 'oferto']);
    comoDispositivo($token)->postJson('/api/solicitudes/31/aviso/omitir')->assertStatus(409)->assertJsonPath('codigo', 'aviso_ya_ofertado');
});

it('responde 404 si la cuenta no recibió ese aviso y 403 al rol de cliente', function (string $accion) {
    comoDispositivo(avaToken($this->mario))->postJson("/api/solicitudes/31/aviso/{$accion}")->assertNotFound()->assertJsonPath('codigo', 'aviso_ajeno');
    comoDispositivo(avaToken($this->luis))->postJson("/api/solicitudes/999/aviso/{$accion}")->assertNotFound();
    comoDispositivo(avaToken($this->rosa))->postJson("/api/solicitudes/31/aviso/{$accion}")->assertForbidden();
})->with(['entregado', 'visto', 'omitir']);
