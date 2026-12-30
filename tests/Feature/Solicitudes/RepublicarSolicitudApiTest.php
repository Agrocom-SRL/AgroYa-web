<?php

use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;

/*
 * `POST /api/solicitudes/{id}/republicar` (ADR 0064): clona una solicitud cancelada en una solicitud nueva, sin cargarla de
 * nuevo. Solo el cliente dueño; una ajena es 404; solo una cancelada; idempotente; abre al mercado o deja en borrador; y
 * `acciones.puede_republicar` lo dice el servidor.
 */

const REPUBLICAR_DISPOSITIVO = '8c1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f77';

beforeEach(function () {
    app()->setLocale('es');
    Carbon::setTestNow('2026-12-02 10:00:00');
    Event::fake([SolicitudAbierta::class]);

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
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'crea_sec_contactos_referencia',
        'create_prv_proveedores_table',
        'create_flo_drones_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_cancelaciones_table',
        'create_neg_mensajes_table',
        'create_neg_preferencias_table',
        'create_flo_dron_fotos_table',
        'create_cal_calificaciones_table',
        'create_cal_moderaciones_table',
        'create_sol_solicitud_cambios_estado_table',
        // `ClienteDeLaCuenta::aprobado()` calcula `falta` consultando `VerificacionDocumental` (ver_documentos) cuando la cuenta no está aprobada.
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        ...Esquema::PENALIZACIONES,
        'agrega_republicacion_a_sol_solicitudes_servicio',
    ]);
    Ubicaciones::sembrar();

    foreach (['sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_rol_permisos', 'sec_permisos', 'sec_usuario_roles', 'sec_roles', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    $rol = DB::table('sec_roles')->insertGetId(['name' => 'cliente', 'description' => 'Cliente', 'ambito' => 'app', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    $permiso = DB::table('sec_permisos')->insertGetId(['code' => 'solicitudes.solicitud.gestionar', 'description' => 'Gestionar', 'ambito' => 'app', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('sec_rol_permisos')->insert(['rol_id' => $rol, 'permiso_id' => $permiso, 'created_at' => $ahora, 'updated_at' => $ahora]);

    $this->ana = republicarCuenta('ana', $rol);
    $this->beto = republicarCuenta('beto', $rol);
    $this->clienteAna = republicarCliente($this->ana->id);
    $this->clienteBeto = republicarCliente($this->beto->id);
    $this->terreno = republicarTerreno($this->clienteAna);
});

afterEach(fn () => Carbon::setTestNow());

function republicarCuenta(string $nombre, int $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($nombre), 'username' => $nombre, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => 'cliente', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => $rol, 'created_at' => $ahora, 'updated_at' => $ahora]);

    return SecUser::query()->findOrFail($id);
}

function republicarCliente(int $usuarioId, string $estado = 'aprobado'): int
{
    return DB::table('sol_clientes')->insertGetId([
        'usuario_id' => $usuarioId, 'nombre' => "Cliente {$usuarioId}", 'telefono' => '70012345',
        'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function republicarTerreno(int $clienteId): int
{
    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false,
        'geometria' => json_encode(['type' => 'Point', 'coordinates' => [-63.18, -17.78]]),
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @param  array<string, mixed>  $cambios */
function republicarSolicitud(int $clienteId, int $terrenoId, array $cambios = []): int
{
    $id = DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80.0000', 'cultivo' => 'Soya',
        'producto_indicado' => 'Glifosato 480 SL, 2 L/ha', 'aporta_producto' => 'cliente',
        'tipo_insumo' => 'liquido', 'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 2, 'limpieza' => 'limpio',
        'observaciones' => 'Entrar por el portón norte', 'precio_ha_propuesto' => '125.0000', 'justificacion_precio' => 'Tarifa de la zona',
        'estado' => 'cancelada', 'motivo_cancelacion' => 'Cambié de idea', 'cancelada_por' => 'cliente',
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA,
        'created_at' => now(), 'updated_at' => now(),
        ...$cambios,
    ]);
    DB::table('sol_solicitud_cambios_estado')->insert(['solicitud_id' => $id, 'estado_anterior' => null, 'estado_nuevo' => 'borrador', 'origen' => 'cliente', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

function republicarComo(SecUser $cuenta): mixed
{
    return comoDispositivo((string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, REPUBLICAR_DISPOSITIVO)->tokenPlano);
}

test('el dueño republica una cancelada: nace una solicitud nueva abierta con lo pedido y sin lo que pasó', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno, [
        'ventana_desde' => '2026-12-05', 'ventana_hasta' => '2026-12-07', 'urgente' => true, 'fecha_limite' => '2026-12-08', 'motivo_urgencia' => 'plaga',
        'proveedor_id' => null, 'monto_estimado' => '10000.00', 'oferta_adjudicada_id' => null,
    ]);

    $respuesta = republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertCreated();
    $nueva = $respuesta->json('solicitud');

    expect($nueva['id'])->not->toBe($origen)
        ->and($nueva)->toMatchArray([
            'estado' => 'abierta', 'terreno_id' => $this->terreno, 'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80.0000',
            'cultivo' => 'Soya', 'producto_indicado' => 'Glifosato 480 SL, 2 L/ha', 'tipo_insumo' => 'liquido', 'productos' => ['herbicida'],
            'numero_aplicaciones' => 2, 'limpieza' => 'limpio', 'observaciones' => 'Entrar por el portón norte', 'precio_ha_propuesto' => '125.0000',
            'justificacion_precio' => 'Tarifa de la zona', 'ventana_desde' => '2026-12-05', 'ventana_hasta' => '2026-12-07', 'urgente' => true,
            'fecha_limite' => '2026-12-08', 'motivo_urgencia' => 'plaga', 'republicada_de_id' => $origen, 'republicada_en_id' => null,
            'motivo_cancelacion' => null, 'cancelada_por' => null, 'rescindida_por' => null, 'proveedor_id' => null,
        ])
        ->and($nueva['uuid_cliente'])->not->toBe(DB::table('sol_solicitudes_servicio')->where('id', $origen)->value('uuid_cliente'))
        ->and($nueva['historial'][0]['motivo'])->toBe("Republicada desde #{$origen}");

    // La cancelada sigue cancelada y apunta a su copia.
    $cancelada = DB::table('sol_solicitudes_servicio')->find($origen);
    expect($cancelada->estado)->toBe('cancelada')->and((int) $cancelada->republicada_en_id)->toBe($nueva['id']);
    Event::assertDispatched(SolicitudAbierta::class, fn (SolicitudAbierta $e): bool => $e->solicitudId === $nueva['id'] && $e->proveedorExcluidoId === null);
});

test('es idempotente: un segundo intento devuelve la misma solicitud nueva con 200 y no duplica', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno);

    $primera = republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertCreated()->json('solicitud.id');
    $segunda = republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertOk()->json('solicitud.id');

    expect($segunda)->toBe($primera)
        ->and(DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $origen)->count())->toBe(1);
    Event::assertDispatchedTimes(SolicitudAbierta::class, 1);
});

test('con publicar en false la copia queda en borrador y no avisa; repetir con publicar la abre sin crear otra', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno);

    $borrador = republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar", ['publicar' => false])->assertCreated();
    expect($borrador->json('solicitud.estado'))->toBe('borrador');
    Event::assertNotDispatched(SolicitudAbierta::class);

    $abierta = republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertOk();
    expect($abierta->json('solicitud.id'))->toBe($borrador->json('solicitud.id'))
        ->and($abierta->json('solicitud.estado'))->toBe('abierta')
        ->and(DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $origen)->count())->toBe(1);
});

test('una solicitud ajena es 404 y no se crea nada', function () {
    $ajena = republicarSolicitud($this->clienteBeto, republicarTerreno($this->clienteBeto));

    republicarComo($this->ana)->postJson("/api/solicitudes/{$ajena}/republicar")->assertNotFound();

    expect(DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $ajena)->count())->toBe(0);
});

test('solo se republica una cancelada: cualquier otro estado es 409', function (string $estado) {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno, ['estado' => $estado, 'motivo_cancelacion' => null, 'cancelada_por' => null]);

    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")
        ->assertStatus(409)->assertJsonPath('codigo', 'estado_no_permite_republicar');

    expect(DB::table('sol_solicitudes_servicio')->count())->toBe(1);
})->with(['borrador', 'abierta', 'con_ofertas', 'adjudicada', 'en_ejecucion', 'finalizada', 'calificada']);

test('rescindida por el proveedor: la copia se abre y el aviso excluye a ese proveedor', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno, ['rescindida_por' => 'proveedor', 'rescindida_en' => now(), 'proveedor_id' => null]);

    // El proveedor de la origen se conserva en la fila; la prueba fija el id sin tocar la tabla de proveedores (sin llaves foráneas en SQLite).
    DB::table('sol_solicitudes_servicio')->where('id', $origen)->update(['proveedor_id' => 77]);

    $nueva = republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertCreated()->json('solicitud');

    expect($nueva['proveedor_id'])->toBeNull()->and($nueva['rescindida_por'])->toBeNull();
    Event::assertDispatched(SolicitudAbierta::class, fn (SolicitudAbierta $e): bool => $e->solicitudId === $nueva['id'] && $e->proveedorExcluidoId === 77);
});

test('rescindida por el cliente: nadie queda excluido del aviso', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno, ['rescindida_por' => 'cliente', 'rescindida_en' => now(), 'proveedor_id' => 77]);

    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertCreated();

    Event::assertDispatched(SolicitudAbierta::class, fn (SolicitudAbierta $e): bool => $e->proveedorExcluidoId === null);
});

test('la fecha deseada vencida y la urgencia que ya no se sostiene se limpian en la copia', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno, [
        'ventana_desde' => '2026-11-20', 'ventana_hasta' => '2026-11-25', 'urgente' => true, 'fecha_limite' => '2026-11-30', 'motivo_urgencia' => 'plaga',
    ]);

    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertCreated()
        ->assertJsonPath('solicitud.ventana_desde', null)
        ->assertJsonPath('solicitud.ventana_hasta', null)
        ->assertJsonPath('solicitud.urgente', false)
        ->assertJsonPath('solicitud.fecha_limite', null)
        ->assertJsonPath('solicitud.motivo_urgencia', null)
        ->assertJsonPath('solicitud.estado', 'abierta');
});

test('si publicar falla por una regla, la copia queda en borrador y responde el error', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno, ['precio_ha_propuesto' => null]);

    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertStatus(422);

    $copia = DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $origen)->first();
    expect($copia)->not->toBeNull()->and($copia->estado)->toBe('borrador');
    Event::assertNotDispatched(SolicitudAbierta::class);

    // Con el precio ya fijado, repetir publica la misma copia.
    DB::table('sol_solicitudes_servicio')->where('id', $copia->id)->update(['precio_ha_propuesto' => '100.0000']);
    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertOk()->assertJsonPath('solicitud.estado', 'abierta');
    expect(DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $origen)->count())->toBe(1);
});

test('una cuenta sin aprobar deja la copia en borrador y recibe cuenta_no_aprobada', function () {
    DB::table('sol_clientes')->where('id', $this->clienteAna)->update(['estado' => 'pendiente']);
    $origen = republicarSolicitud($this->clienteAna, $this->terreno);

    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertStatus(403)->assertJsonPath('codigo', 'cuenta_no_aprobada');

    expect(DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $origen)->value('estado'))->toBe('borrador');
});

test('un terreno que ya no existe impide republicar', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno);
    DB::table('sol_terrenos')->where('id', $this->terreno)->update(['deleted_at' => now()]);

    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertStatus(422)->assertJsonValidationErrors('terreno_id');

    expect(DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $origen)->count())->toBe(0);
});

test('acciones.puede_republicar lo decide el servidor: cancelada, del dueño, con terreno y sin republicar', function () {
    $origen = republicarSolicitud($this->clienteAna, $this->terreno);
    $abierta = republicarSolicitud($this->clienteAna, $this->terreno, ['estado' => 'abierta', 'motivo_cancelacion' => null, 'cancelada_por' => null]);

    republicarComo($this->ana)->getJson("/api/solicitudes/{$origen}")->assertOk()->assertJsonPath('solicitud.acciones.puede_republicar', true);
    republicarComo($this->ana)->getJson("/api/solicitudes/{$abierta}")->assertOk()->assertJsonPath('solicitud.acciones.puede_republicar', false);

    republicarComo($this->ana)->postJson("/api/solicitudes/{$origen}/republicar")->assertCreated();
    republicarComo($this->ana)->getJson("/api/solicitudes/{$origen}")->assertOk()
        ->assertJsonPath('solicitud.acciones.puede_republicar', false)
        ->assertJsonPath('solicitud.republicada_en_id', DB::table('sol_solicitudes_servicio')->where('republicada_de_id', $origen)->value('id'));

    $sinTerreno = republicarSolicitud($this->clienteAna, republicarTerreno($this->clienteAna));
    DB::table('sol_terrenos')->where('id', DB::table('sol_solicitudes_servicio')->where('id', $sinTerreno)->value('terreno_id'))->update(['deleted_at' => now()]);
    republicarComo($this->ana)->getJson("/api/solicitudes/{$sinTerreno}")->assertOk()->assertJsonPath('solicitud.acciones.puede_republicar', false);
});

test('sin token responde 401', function () {
    $this->postJson('/api/solicitudes/1/republicar')->assertUnauthorized();
});
