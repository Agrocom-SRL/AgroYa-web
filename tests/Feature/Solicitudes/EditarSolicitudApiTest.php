<?php

use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Negociacion\Infraestructura\Oyentes\AvisarSolicitudEditada;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudEditada;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;

/*
 * `PATCH /api/solicitudes/{id}` (ADR 0065): el cliente edita su solicitud hasta antes de adjudicar. Solo el dueño (una ajena es
 * 404); en borrador, abierta y con_ofertas (desde adjudicada, 409); un cambio de fondo cierra las ofertas vigentes y avisa; uno
 * menor las deja y avisa a quienes ofertaron; sin cambios no avisa; y `acciones` dice qué se puede editar.
 */

const EDITAR_DISPOSITIVO = '5d9e1b34-72aa-4f7c-8f10-0c3a9d6e2b11';
const EDITAR_PROVEEDOR_A = 7;
const EDITAR_PROVEEDOR_B = 8;
const EDITAR_USUARIO_A = 701;
const EDITAR_USUARIO_B = 801;

beforeEach(function () {
    app()->setLocale('es');
    Carbon::setTestNow('2026-12-02 10:00:00');
    Event::fake([AvisoDeNegociacion::class, EstadoDeSolicitudCambio::class, SolicitudAbierta::class]);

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
        ...Esquema::PENALIZACIONES,
        'agrega_republicacion_a_sol_solicitudes_servicio',
    ]);
    Ubicaciones::sembrar();

    foreach (['neg_preferencias', 'neg_ofertas', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_rol_permisos', 'sec_permisos', 'sec_usuario_roles', 'sec_roles', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    $rol = DB::table('sec_roles')->insertGetId(['name' => 'cliente', 'description' => 'Cliente', 'ambito' => 'app', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    $permiso = DB::table('sec_permisos')->insertGetId(['code' => 'solicitudes.solicitud.gestionar', 'description' => 'Gestionar', 'ambito' => 'app', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('sec_rol_permisos')->insert(['rol_id' => $rol, 'permiso_id' => $permiso, 'created_at' => $ahora, 'updated_at' => $ahora]);

    $this->ana = editarCuenta('ana', $rol);
    $this->beto = editarCuenta('beto', $rol);
    $this->clienteAna = editarCliente($this->ana->id);
    $this->clienteBeto = editarCliente($this->beto->id);
    $this->terreno = editarTerreno($this->clienteAna, 'La Esperanza', '200.0000');

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([
        EDITAR_PROVEEDOR_A => new DatosProveedor(EDITAR_PROVEEDOR_A, EDITAR_USUARIO_A, 'independiente', 'Fumigaciones Siete', 'aprobado'),
        EDITAR_PROVEEDOR_B => new DatosProveedor(EDITAR_PROVEEDOR_B, EDITAR_USUARIO_B, 'independiente', 'Fumigaciones Ocho', 'aprobado'),
    ]));
});

afterEach(fn () => Carbon::setTestNow());

function editarCuenta(string $nombre, int $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($nombre), 'username' => $nombre, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => 'cliente', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => $rol, 'created_at' => $ahora, 'updated_at' => $ahora]);

    return SecUser::query()->findOrFail($id);
}

function editarCliente(int $usuarioId): int
{
    return DB::table('sol_clientes')->insertGetId([
        'usuario_id' => $usuarioId, 'nombre' => "Cliente {$usuarioId}", 'telefono' => '70012345',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function editarTerreno(int $clienteId, string $nombre, string $hectareas, string $provincia = Ubicaciones::PROVINCIA): int
{
    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId, 'nombre' => $nombre, 'hectareas' => $hectareas, 'cultivo' => 'Soya', 'acceso_dificil' => false,
        'geometria' => json_encode(['type' => 'Point', 'coordinates' => [-63.18, -17.78]]),
        'departamento_codigo' => $provincia === '0301' ? '03' : Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => $provincia,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @param  array<string, mixed>  $cambios */
function editarSolicitud(int $clienteId, int $terrenoId, string $estado = 'abierta', array $cambios = []): int
{
    $id = DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80.0000', 'cultivo' => 'Soya',
        'producto_indicado' => 'Glifosato 480 SL, 2 L/ha', 'aporta_producto' => 'cliente',
        'tipo_insumo' => 'liquido', 'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 2, 'limpieza' => 'limpio',
        'observaciones' => 'Entrar por el portón norte', 'precio_ha_propuesto' => '125.0000', 'monto_estimado' => '10000.00',
        'estado' => $estado, 'publicada_en' => $estado === 'borrador' ? null : now(),
        'departamento_codigo' => $estado === 'borrador' ? null : Ubicaciones::DEPARTAMENTO,
        'provincia_codigo' => $estado === 'borrador' ? null : Ubicaciones::PROVINCIA,
        'created_at' => now(), 'updated_at' => now(),
        ...$cambios,
    ]);
    DB::table('sol_solicitud_cambios_estado')->insert(['solicitud_id' => $id, 'estado_anterior' => null, 'estado_nuevo' => 'borrador', 'origen' => 'cliente', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

function editarOferta(int $solicitud, int $proveedor, string $estado = 'vigente'): int
{
    return DB::table('neg_ofertas')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'solicitud_id' => $solicitud, 'proveedor_id' => $proveedor, 'numero' => 1, 'autor' => 'proveedor',
        'tipo' => 'contraoferta', 'precio_ha' => '120.0000', 'monto_estimado' => '9600.00', 'estado' => $estado, 'es_definitiva' => false,
        'vence_en' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function editarComo(SecUser $cuenta): mixed
{
    return comoDispositivo((string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, EDITAR_DISPOSITIVO)->tokenPlano);
}

/** @return list<AvisoDeNegociacion> */
function editarAvisos(?string $tipo = null): array
{
    $avisos = Event::dispatched(AvisoDeNegociacion::class)->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])->all();

    return array_values(array_filter($avisos, fn (AvisoDeNegociacion $a): bool => $tipo === null || $a->tipo === $tipo));
}

function editarSinAvisos(): void
{
    Event::assertNotDispatched(AvisoDeNegociacion::class);
}

test('el dueño edita en borrador, abierta y con_ofertas; el historial lo registra y sigue en su estado', function (string $estado) {
    $id = editarSolicitud($this->clienteAna, $this->terreno, $estado);

    $respuesta = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['observaciones' => 'Llamar antes de llegar', 'numero_aplicaciones' => 3])->assertOk();

    expect($respuesta->json('solicitud'))->toMatchArray(['estado' => $estado, 'observaciones' => 'Llamar antes de llegar', 'numero_aplicaciones' => 3]);
    $historial = collect($respuesta->json('solicitud.historial'))->last();
    expect($historial['motivo'])->toBe('Editada: número de aplicaciones, observaciones')
        ->and($historial['origen'])->toBe('cliente');
})->with(['borrador', 'abierta', 'con_ofertas']);

test('una solicitud ajena responde 404 y no cambia', function () {
    $ajena = editarSolicitud($this->clienteBeto, editarTerreno($this->clienteBeto, 'Ajeno', '100.0000'));

    editarComo($this->ana)->patchJson("/api/solicitudes/{$ajena}", ['observaciones' => 'Hackeo'])->assertNotFound();

    expect(DB::table('sol_solicitudes_servicio')->where('id', $ajena)->value('observaciones'))->toBe('Entrar por el portón norte');
    editarSinAvisos();
});

test('desde adjudicada ya no se edita: 409 estado_no_permite_edicion y no cambia nada', function (string $estado) {
    $id = editarSolicitud($this->clienteAna, $this->terreno, $estado);

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['observaciones' => 'Tarde'])
        ->assertStatus(409)->assertJsonPath('codigo', 'estado_no_permite_edicion');

    expect(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('observaciones'))->toBe('Entrar por el portón norte')
        ->and(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->count())->toBe(1);
    editarSinAvisos();
})->with(['adjudicada', 'en_ejecucion', 'finalizada', 'calificada', 'cancelada', 'en_reclamo']);

test('un cambio menor deja las ofertas vigentes y avisa solo a quienes ofertaron', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'con_ofertas');
    $ofertaA = editarOferta($id, EDITAR_PROVEEDOR_A);

    $respuesta = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['observaciones' => 'Entrar por el sur', 'limpieza' => 'algunos_obstaculos'])->assertOk();

    expect($respuesta->json('solicitud.estado'))->toBe('con_ofertas')
        ->and(DB::table('neg_ofertas')->where('id', $ofertaA)->value('estado'))->toBe('vigente');

    $avisos = editarAvisos('solicitud_editada');
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0]->usuarios)->toBe([EDITAR_USUARIO_A])
        ->and($avisos[0]->parametros['campos'])->toBe('limpieza del terreno, observaciones')
        ->and(editarAvisos('oferta_retirada'))->toBe([])
        ->and(editarAvisos('nueva_solicitud_abierta'))->toBe([]);
    // El cliente refresca su pantalla en vivo; los operadores sin oferta no reciben nada.
    Event::assertDispatched(EstadoDeSolicitudCambio::class, fn (EstadoDeSolicitudCambio $e): bool => $e->tipo === 'solicitud_editada' && in_array($this->ana->id, $e->usuarios, true));
});

test('un cambio de fondo cierra las ofertas vigentes, reabre la solicitud y avisa a esos operadores', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'con_ofertas');
    $vigenteA = editarOferta($id, EDITAR_PROVEEDOR_A);
    $rechazadaB = editarOferta($id, EDITAR_PROVEEDOR_B, 'rechazada');

    $respuesta = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['hectareas_solicitadas' => '120'])->assertOk();

    expect($respuesta->json('solicitud'))->toMatchArray(['estado' => 'abierta', 'hectareas_solicitadas' => '120.0000', 'monto_estimado' => '15000.00'])
        ->and(DB::table('neg_ofertas')->where('id', $vigenteA)->value('estado'))->toBe('cerrada')
        ->and(DB::table('neg_ofertas')->where('id', $rechazadaB)->value('estado'))->toBe('rechazada');

    $avisos = editarAvisos('oferta_retirada');
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0]->usuarios)->toBe([EDITAR_USUARIO_A])
        ->and($avisos[0]->parametros['motivo'])->toBe('la solicitud cambió y tu oferta se cerró; puedes volver a ofertar')
        ->and(editarAvisos('solicitud_editada'))->toBe([]);
});

test('cada campo de fondo y cada campo menor se clasifican como corresponde', function (array $cambio, bool $cierraOfertas) {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'con_ofertas');
    $oferta = editarOferta($id, EDITAR_PROVEEDOR_A);

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", $cambio)->assertOk();

    expect(DB::table('neg_ofertas')->where('id', $oferta)->value('estado'))->toBe($cierraOfertas ? 'cerrada' : 'vigente');
})->with([
    'cultivo (fondo)' => [['cultivo' => 'Maíz'], true],
    'número de aplicaciones (fondo)' => [['numero_aplicaciones' => 1], true],
    'tipo de aplicación (fondo)' => [['tipo_aplicacion' => 'fungicida'], true],
    'tipo de insumo (fondo)' => [['tipo_insumo' => 'solido', 'productos' => ['fertilizante']], true],
    'fecha deseada (menor)' => [['ventana_desde' => '2026-12-20', 'ventana_hasta' => '2026-12-22'], false],
    'urgencia (menor)' => [['urgente' => true, 'fecha_limite' => '2026-12-08', 'motivo_urgencia' => 'plaga'], false],
    'quién aporta el producto (menor)' => [['aporta_producto' => 'proveedor'], false],
    'productos (menor)' => [['productos' => ['herbicida', 'coadyuvante']], false],
    'producto indicado (menor)' => [['producto_indicado' => 'Glifosato 360'], false],
    'justificación (menor)' => [['justificacion_precio' => 'Es la tarifa de la zona'], false],
    'ampliar a otros departamentos (menor)' => [['amplia_a_otros_departamentos' => true], false],
    'limpieza (menor)' => [['limpieza' => 'muchos_obstaculos'], false],
    'disposición de los lotes (menor)' => [['disposicion_lotes' => 'distantes'], false],
]);

test('la disposición de los lotes se guarda, se devuelve y se puede quitar', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'abierta');

    $solicitud = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['disposicion_lotes' => 'separados'])->assertOk()->json('solicitud');

    expect($solicitud['disposicion_lotes'])->toBe('separados')
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('disposicion_lotes'))->toBe('separados');

    $solicitud = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['disposicion_lotes' => null])->assertOk()->json('solicitud');

    expect($solicitud['disposicion_lotes'])->toBeNull()
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('disposicion_lotes'))->toBeNull();
});

test('un cambio de precio reutiliza el aviso de precio cambiado y no manda otro de edición', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'con_ofertas');
    $oferta = editarOferta($id, EDITAR_PROVEEDOR_A);

    $respuesta = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['precio_ha_propuesto' => '130'])->assertOk();

    expect($respuesta->json('solicitud'))->toMatchArray(['precio_ha_propuesto' => '130.0000', 'monto_estimado' => '10400.00'])
        ->and(DB::table('neg_ofertas')->where('id', $oferta)->value('estado'))->toBe('vigente');
    $precio = editarAvisos('precio_cambiado');
    expect($precio)->toHaveCount(1)
        ->and($precio[0]->usuarios)->toBe([EDITAR_USUARIO_A])
        ->and($precio[0]->claveEvento)->toBe("precio_cambiado:{$id}:130.0000")
        ->and(editarAvisos('solicitud_editada'))->toBe([]);
});

test('sin cambios reales responde 200 sin historial ni avisos', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'con_ofertas');
    editarOferta($id, EDITAR_PROVEEDOR_A);

    // Los mismos valores (el decimal con otra escala y los productos en otro orden) no son un cambio.
    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", [
        'hectareas_solicitadas' => '80', 'precio_ha_propuesto' => '125.00', 'observaciones' => ' Entrar por el portón norte ', 'productos' => ['herbicida'],
    ])->assertOk()->assertJsonPath('solicitud.estado', 'con_ofertas');
    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", [])->assertOk();

    expect(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->count())->toBe(1);
    editarSinAvisos();
    Event::assertNotDispatched(EstadoDeSolicitudCambio::class);
});

test('el aviso de edición es idempotente: reentregar el mismo hecho repite la misma clave', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'con_ofertas');
    editarOferta($id, EDITAR_PROVEEDOR_A);
    $evento = new SolicitudEditada($id, ['observaciones'], false, 'abc123def456', $this->ana->id, '125.0000', ['hectareas' => '80.0000', 'departamento_codigo' => '07', 'tipo_aplicacion' => 'herbicida'], ['hectareas' => '80.0000', 'departamento_codigo' => '07', 'tipo_aplicacion' => 'herbicida']);

    app(AvisarSolicitudEditada::class)->handle($evento);
    app(AvisarSolicitudEditada::class)->handle($evento);

    $claves = array_map(fn (AvisoDeNegociacion $a): string => $a->claveEvento, editarAvisos('solicitud_editada'));
    expect($claves)->toBe(["solicitud_editada:{$id}:abc123def456", "solicitud_editada:{$id}:abc123def456"]);

    // Y dos ediciones distintas llevan huellas distintas.
    $primera = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['observaciones' => 'Uno'])->assertOk();
    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['observaciones' => 'Dos'])->assertOk();
    $reales = array_values(array_filter(array_map(fn (AvisoDeNegociacion $a): string => $a->claveEvento, editarAvisos('solicitud_editada')), fn (string $c): bool => ! str_ends_with($c, 'abc123def456')));
    expect($reales)->toHaveCount(2)->and($reales[0])->not->toBe($reales[1])->and($primera->json('solicitud.id'))->toBe($id);
});

test('acciones.puede_editar y campos_editables salen del servidor según el estado y el dueño', function () {
    $abierta = editarSolicitud($this->clienteAna, $this->terreno, 'abierta');
    $adjudicada = editarSolicitud($this->clienteAna, $this->terreno, 'adjudicada');

    $acciones = editarComo($this->ana)->getJson("/api/solicitudes/{$abierta}")->assertOk()->json('solicitud.acciones');
    expect($acciones['puede_editar'])->toBeTrue()
        ->and($acciones['campos_editables'])->toContain('hectareas_solicitadas', 'terreno_id', 'precio_ha_propuesto', 'observaciones')
        ->and($acciones['puede_republicar'])->toBeFalse();

    $cerrada = editarComo($this->ana)->getJson("/api/solicitudes/{$adjudicada}")->assertOk()->json('solicitud.acciones');
    expect($cerrada)->toMatchArray(['puede_editar' => false, 'campos_editables' => [], 'puede_republicar' => false]);

    // La respuesta del PATCH trae las acciones ya calculadas, y el listado también.
    editarComo($this->ana)->patchJson("/api/solicitudes/{$abierta}", ['observaciones' => 'x'])->assertJsonPath('solicitud.acciones.puede_editar', true);
    $listado = collect(editarComo($this->ana)->getJson('/api/solicitudes')->assertOk()->json('solicitudes'))->keyBy('id');
    expect($listado[$abierta]['acciones']['puede_editar'])->toBeTrue()->and($listado[$adjudicada]['acciones']['campos_editables'])->toBe([]);
});

test('un operador que antes no coincidía con sus filtros y ahora sí recibe el aviso de nueva solicitud; nadie más', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'abierta');
    // El proveedor A quiere 100 ha o más (80 no le llegaba); el B no tiene filtros y ya recibió el aviso original.
    DB::table('neg_preferencias')->insert(['usuario_id' => EDITAR_USUARIO_A, 'nuevas_solicitudes' => true, 'filtros' => json_encode(['hectareas_minimas' => '100.0000']), 'created_at' => now(), 'updated_at' => now()]);

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['hectareas_solicitadas' => '150'])->assertOk();

    $nuevas = editarAvisos('nueva_solicitud_abierta');
    expect($nuevas)->toHaveCount(1)
        ->and($nuevas[0]->usuarios)->toBe([EDITAR_USUARIO_A])
        ->and($nuevas[0]->claveEvento)->toBe("nueva_solicitud_abierta:{$id}");
});

test('ampliar a otros departamentos avisa de «nueva solicitud» al operador que declaró solo otros departamentos; sin ampliar no', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'abierta');
    // Los dos trabajan en Cochabamba; la solicitud es de Santa Cruz, así que antes de la ampliación ninguno la recibía.
    DB::table('neg_preferencias')->insert(['usuario_id' => EDITAR_USUARIO_A, 'nuevas_solicitudes' => true, 'filtros' => json_encode(['departamentos_trabajo' => ['03']]), 'created_at' => now(), 'updated_at' => now()]);

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['observaciones' => 'Otra'])->assertOk();
    expect(editarAvisos('nueva_solicitud_abierta'))->toBe([]);

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['amplia_a_otros_departamentos' => true])->assertOk();

    $nuevas = editarAvisos('nueva_solicitud_abierta');
    expect($nuevas)->toHaveCount(1)
        ->and($nuevas[0]->usuarios)->toContain(EDITAR_USUARIO_A)
        ->and((bool) DB::table('sol_solicitudes_servicio')->where('id', $id)->value('amplia_a_otros_departamentos'))->toBeTrue();
});

test('la edición de una republicación no avisa de «nueva solicitud» al proveedor que rescindió la solicitud origen', function () {
    $origen = editarSolicitud($this->clienteAna, $this->terreno, 'cancelada', ['proveedor_id' => EDITAR_PROVEEDOR_A, 'rescindida_por' => 'proveedor']);
    $copia = editarSolicitud($this->clienteAna, $this->terreno, 'abierta', ['republicada_de_id' => $origen]);
    // El proveedor A quería 100 ha o más: con 150 ahora le coincidiría, pero él rescindió el origen.
    DB::table('neg_preferencias')->insert(['usuario_id' => EDITAR_USUARIO_A, 'nuevas_solicitudes' => true, 'filtros' => json_encode(['hectareas_minimas' => '100.0000']), 'created_at' => now(), 'updated_at' => now()]);

    editarComo($this->ana)->patchJson("/api/solicitudes/{$copia}", ['hectareas_solicitadas' => '150'])->assertOk();

    expect(editarAvisos('nueva_solicitud_abierta'))->toBe([]);
});

test('una edición que no cambia a quién le interesa no repite el aviso de nueva solicitud', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'abierta');

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['hectareas_solicitadas' => '90', 'observaciones' => 'Otra'])->assertOk();

    expect(editarAvisos('nueva_solicitud_abierta'))->toBe([]);
});

test('cambiar de terreno recalcula la ubicación congelada, deja la limpieza del terreno nuevo y cierra las ofertas', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'con_ofertas');
    $oferta = editarOferta($id, EDITAR_PROVEEDOR_A);
    $otro = editarTerreno($this->clienteAna, 'El Triunfo', '300.0000', '0301');
    DB::table('sol_terrenos')->where('id', $otro)->update(['municipio' => 'Quillacollo', 'limpieza' => 'muchos_obstaculos']);

    $solicitud = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['terreno_id' => $otro])->assertOk()->json('solicitud');

    expect($solicitud)->toMatchArray(['terreno_id' => $otro, 'departamento_codigo' => '03', 'provincia_codigo' => '0301', 'municipio' => 'Quillacollo', 'limpieza' => 'muchos_obstaculos', 'estado' => 'abierta'])
        ->and(DB::table('neg_ofertas')->where('id', $oferta)->value('estado'))->toBe('cerrada');
});

test('un terreno ajeno es 404, y las hectáreas no pueden superar las del terreno', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'abierta');
    $ajeno = editarTerreno($this->clienteBeto, 'Ajeno', '500.0000');

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['terreno_id' => $ajeno])->assertNotFound();
    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['hectareas_solicitadas' => '250'])->assertStatus(422);

    expect(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('terreno_id'))->toBe($this->terreno)
        ->and((float) DB::table('sol_solicitudes_servicio')->where('id', $id)->value('hectareas_solicitadas'))->toBe(80.0);
});

test('las reglas de publicar valen al editar: precio, fecha deseada, urgencia y productos del tipo de insumo', function (array $cuerpo, string $campo) {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'abierta');

    editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", $cuerpo)->assertStatus(422)->assertJsonValidationErrors($campo);

    expect(DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->count())->toBe(1);
})->with([
    'precio en cero' => [['precio_ha_propuesto' => '0'], 'precio_ha_propuesto'],
    'precio sobre el tope' => [['precio_ha_propuesto' => '20000'], 'precio_ha_propuesto'],
    'fecha deseada pasada' => [['ventana_desde' => '2026-11-01', 'ventana_hasta' => '2026-11-02'], 'ventana_hasta'],
    'urgente sin fecha límite' => [['urgente' => true], 'fecha_limite'],
    'producto de otro tipo de insumo' => [['productos' => ['semilla_pasto']], 'productos'],
    'sin producto alguno' => [['producto_indicado' => null, 'productos' => []], 'producto_indicado'],
    'disposición de los lotes fuera del catálogo' => [['disposicion_lotes' => 'dispersos'], 'disposicion_lotes'],
]);

test('el cambio de fondo en borrador no avisa ni toca ofertas, y la ubicación sigue sin congelar', function () {
    $id = editarSolicitud($this->clienteAna, $this->terreno, 'borrador');
    $otro = editarTerreno($this->clienteAna, 'El Triunfo', '300.0000', '0301');

    $solicitud = editarComo($this->ana)->patchJson("/api/solicitudes/{$id}", ['terreno_id' => $otro, 'hectareas_solicitadas' => '250'])->assertOk()->json('solicitud');

    expect($solicitud)->toMatchArray(['estado' => 'borrador', 'terreno_id' => $otro, 'departamento_codigo' => null]);
    editarSinAvisos();
});
