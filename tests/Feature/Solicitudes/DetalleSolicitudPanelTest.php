<?php

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudFinalizada;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\SolicitudesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\FinalizarTrabajoDesdePanelRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;

/*
 * Ficha de una solicitud en el panel (`GET /panel/solicitudes/{solicitud}`): el título es el nombre de la propiedad,
 * la ubicación sale con nombres del catálogo (sin «comunidad»), el enlace a Google Maps usa el centroide del terreno y
 * el mapa de lectura aparece solo si hay punto. Se llama al controlador y se renderiza la vista contra el esquema real.
 */

/** @var list<string> permisos que concede la autorización de la prueba */
function detallePermisos(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();
    // Sin middleware de sesión no hay `$errors`: lo comparte la prueba, vacío.
    view()->share('errors', new ViewErrorBag);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_sol_terreno_fotos_table',
        'create_sol_clientes_table',
        'create_prv_proveedores_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_mensajes_table',
        'create_sol_solicitud_cambios_estado_table',
        ...Esquema::PENALIZACIONES,
    ]);
    Ubicaciones::sembrar();

    foreach (['sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, detallePermisos(), true);
        }

        public function cascara(Request $request): array
        {
            return [
                'menu' => [], 'roles' => [], 'rolActivoId' => 1, 'activeRoleLabel' => 'Administrador', 'userName' => 'Oficina',
                'tema' => 'light', 'zonaHoraria' => 'America/La_Paz', 'notifications' => [], 'menuBadges' => [], 'version' => 'test',
            ];
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/panel';
        }
    });

    detallePermisos(['solicitudes.solicitud.ver']);
    $this->actingAs((new SecUser)->forceFill(['id' => 900, 'name' => 'Oficina']), 'interno');

    $this->clienteId = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => 701, 'nombre' => 'Agro San Rafael', 'telefono' => '70012345',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

/** @param  array<string, mixed>  $terreno */
function detalleSolicitud(int $clienteId, array $terreno = []): int
{
    $terrenoId = DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'acceso_dificil' => false,
        'geometria' => null, 'latitud' => null, 'longitud' => null,
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'municipio' => 'Warnes',
        'created_at' => now(), 'updated_at' => now(),
        ...$terreno,
    ]);

    $id = DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '80.0000', 'cultivo' => 'Soya',
        'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'tipo_insumo' => 'liquido',
        'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 1, 'limpieza' => 'limpio',
        'estado' => 'abierta', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('sol_solicitud_cambios_estado')->insert(['solicitud_id' => $id, 'estado_anterior' => null, 'estado_nuevo' => 'abierta', 'origen' => 'cliente', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

function detalleRenderizar(int $id): string
{
    return app()->call([app(SolicitudesController::class), 'show'], [
        'request' => Request::create('/panel/solicitudes/'.$id),
        'solicitud' => SolicitudServicio::query()->findOrFail($id),
    ])->render();
}

test('el título es el nombre de la propiedad y «Solicitud #id» pasa a subtítulo', function () {
    $id = detalleSolicitud($this->clienteId);

    $html = detalleRenderizar($id);

    expect($html)->toContain('La Esperanza')
        ->and($html)->toContain("Solicitud #{$id} · Agro San Rafael");
});

test('la disposición de los lotes es un campo con etiqueta y valor, y «—» si el cliente no la dio', function () {
    $id = detalleSolicitud($this->clienteId);
    $sinDato = detalleRenderizar($id);

    expect($sinDato)->toContain('Disposición de los lotes')
        ->and($sinDato)->toContain('7 campos');

    DB::table('sol_solicitudes_servicio')->where('id', $id)->update(['disposicion_lotes' => 'separados']);
    $html = detalleRenderizar($id);

    expect($html)->toMatch('/ag-detalle__campo-label">Disposición de los lotes<\/p>\s*<p class="ag-detalle__campo-valor">Separados<\/p>/');
});

test('la ubicación sale con nombres del catálogo y sin «comunidad»', function () {
    $html = detalleRenderizar(detalleSolicitud($this->clienteId));

    expect($html)->toContain('Warnes')
        ->and($html)->toContain('Santa Cruz')
        ->and(mb_strtolower($html))->not->toContain('comunidad');
});

test('con latitud y longitud muestra el mapa con el polígono y el enlace a Google Maps', function () {
    $geometria = ['type' => 'Polygon', 'coordinates' => [[[-63.19, -17.79], [-63.17, -17.79], [-63.17, -17.77], [-63.19, -17.77], [-63.19, -17.79]]]];
    $id = detalleSolicitud($this->clienteId, ['geometria' => json_encode($geometria), 'latitud' => '-17.7800000', 'longitud' => '-63.1800000']);

    $html = detalleRenderizar($id);

    expect($html)->toContain('data-ag-mapa-punto')
        ->and($html)->toContain('data-geometria=')
        ->and($html)->toContain('href="https://www.google.com/maps/search/?api=1&amp;query=-17.7800000,-63.1800000"')
        ->and($html)->toContain('target="_blank"')
        ->and($html)->toContain('rel="noopener"')
        ->and($html)->toContain('ag-mapa-punto__enlace')
        ->and($html)->toContain('Abrir en Google Maps');
});

test('sin latitud y longitud no hay mapa ni enlace y se explica por qué', function () {
    $html = detalleRenderizar(detalleSolicitud($this->clienteId));

    expect($html)->not->toContain('data-ag-mapa-punto')
        ->and($html)->not->toContain('google.com/maps')
        ->and($html)->toContain('Esta propiedad todavía no tiene un punto en el mapa.');
});

test('sin el permiso de ver solicitudes responde 403', function () {
    detallePermisos([]);
    $id = detalleSolicitud($this->clienteId);

    expect(fn () => detalleRenderizar($id))->toThrow(HttpException::class);
});

function detalleFinalizar(int $id, string $motivo = 'El operador no lo marcó y el cliente confirmó que terminó.'): RedirectResponse
{
    $solicitud = SolicitudServicio::query()->findOrFail($id);
    $pedido = FinalizarTrabajoDesdePanelRequest::create("/panel/solicitudes/{$id}/finalizar", 'POST', ['motivo' => $motivo]);
    $pedido->setContainer(app())->setRedirector(app('redirect'))->setUserResolver(fn () => auth('interno')->user());
    $pedido->validateResolved();

    return app()->call([app(SolicitudesController::class), 'finalizar'], ['request' => $pedido, 'solicitud' => $solicitud]);
}

test('el administrador finaliza un trabajo en curso con motivo: mismo monto y plazo, historial, bitácora y aviso a las dos partes', function (string $estado) {
    Event::fake([SolicitudFinalizada::class]);
    detallePermisos(['solicitudes.solicitud.ver', 'solicitudes.solicitud.finalizar']);
    $id = detalleSolicitud($this->clienteId);
    DB::table('sol_solicitudes_servicio')->where('id', $id)->update(['estado' => $estado, 'proveedor_id' => 7, 'precio_ha_acordado' => '118.1250']);
    $monto = bcmul((string) SolicitudServicio::query()->findOrFail($id)->hectareas_solicitadas, '118.1250', 2);

    expect(detalleRenderizar($id))->toContain('solicitud-finalizar-modal')->toContain('Finalizar trabajo');

    detalleFinalizar($id);

    $solicitud = SolicitudServicio::query()->findOrFail($id);
    $paso = DB::table('sol_solicitud_cambios_estado')->where('solicitud_id', $id)->where('estado_nuevo', 'finalizada')->first();

    expect($solicitud->estado->value)->toBe('finalizada')
        ->and($solicitud->monto_final)->toBe($monto)
        ->and($solicitud->finalizada_en)->not->toBeNull()
        ->and($paso->motivo)->toBe('El operador no lo marcó y el cliente confirmó que terminó.')
        ->and((array) $paso)->toContain('administrador')
        ->and(DB::table('plt_bitacoras')->where('tabla', 'sol_solicitudes_servicio')->where('registro_id', $id)->exists())->toBeTrue();
    Event::assertDispatched(SolicitudFinalizada::class, fn (SolicitudFinalizada $e): bool => $e->finalizadaPor === 'administrador' && $e->proveedorId === 7 && $e->montoFinal === $monto);

    expect(detalleRenderizar($id))->not->toContain('solicitud-finalizar-modal');
})->with(['adjudicada', 'en_ejecucion']);

test('sin el permiso no hay botón ni se finaliza; sin motivo tampoco', function () {
    $id = detalleSolicitud($this->clienteId);
    DB::table('sol_solicitudes_servicio')->where('id', $id)->update(['estado' => 'adjudicada', 'proveedor_id' => 7, 'precio_ha_acordado' => '100.0000']);

    expect(detalleRenderizar($id))->not->toContain('solicitud-finalizar-modal')
        ->and(fn () => detalleFinalizar($id))->toThrow(HttpException::class);

    detallePermisos(['solicitudes.solicitud.ver', 'solicitudes.solicitud.finalizar']);
    expect(fn () => detalleFinalizar($id, ''))->toThrow(ValidationException::class)
        ->and(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('estado'))->toBe('adjudicada');
});

test('finalizar desde el panel lo que ya no está en curso no cambia nada', function () {
    Event::fake([SolicitudFinalizada::class]);
    detallePermisos(['solicitudes.solicitud.ver', 'solicitudes.solicitud.finalizar']);
    $id = detalleSolicitud($this->clienteId);
    DB::table('sol_solicitudes_servicio')->where('id', $id)->update(['estado' => 'abierta']);

    detalleFinalizar($id);

    expect(DB::table('sol_solicitudes_servicio')->where('id', $id)->value('estado'))->toBe('abierta');
    Event::assertNotDispatched(SolicitudFinalizada::class);
});

test('la ficha muestra las fotos del avance con su comentario y las sirve con el permiso de ver', function () {
    Storage::fake('local');
    $id = detalleSolicitud($this->clienteId);
    DB::table('sol_solicitudes_servicio')->where('id', $id)->update(['estado' => 'finalizada', 'proveedor_id' => 7]);
    expect(detalleRenderizar($id))->toContain('El operador todavía no subió fotos del avance.');

    Storage::disk('local')->put("servicios/{$id}/avances/a.jpg", 'x');
    $autor = DB::table('sec_usuarios')->insertGetId(['name' => 'Olga Operadora', 'username' => 'olga.operadora', 'password' => 'x', 'type' => 'interno', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    $avance = DB::table('sol_solicitud_avances')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'solicitud_id' => $id, 'autor_usuario_id' => $autor, 'archivo' => "servicios/{$id}/avances/a.jpg",
        'hash' => str_repeat('a', 64), 'bytes' => 1, 'comentario' => 'Lote norte listo', 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(detalleRenderizar($id))->toContain('Lote norte listo')->toContain("/panel/solicitudes/avances/{$avance}/archivo?variante=miniatura");

    $servir = fn () => app()->call([app(SolicitudesController::class), 'avance'], ['request' => Request::create('/'), 'avance' => $avance]);
    expect($servir()->getStatusCode())->toBe(200);
    detallePermisos(['otro']);
    expect($servir)->toThrow(HttpException::class);
});
