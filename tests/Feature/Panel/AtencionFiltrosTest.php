<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use App\Dominios\Reclamos\Infraestructura\Eloquent\Reclamo;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;

/*
 * Filtro Cliente / Operador en las tres pantallas de Atención (ADR 0096, F3): Soporte, Reclamos y Reportes del chat.
 * Cada pantalla se filtra por quien escribió, abrió o reportó (columna `tipo_cuenta`/`abierta_por_rol`/`reportante_rol`,
 * valor de base `cliente` o `proveedor`); un valor desconocido se ignora, igual que ya pasa con `estado`.
 */

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sop_tickets_table',
        'create_rcl_reclamos_table',
        'create_neg_reportes_table',
    ]);

    foreach (['neg_reportes', 'rcl_reclamos', 'sop_tickets', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();

    $this->admin = afCuentaPanel('ana.panel', 'administrador');
    $this->cuentaCliente = afCuentaApp('rosa', 'cliente');
    $this->cuentaProveedor = afCuentaApp('luis', 'proveedor');

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return $request->user('interno')?->tienePermisoEnRol($codigoPermiso, (int) $request->session()->get('sec_rol_activo_id')) ?? false;
        }

        public function cascara(Request $request): array
        {
            return [
                'menu' => [], 'roles' => collect(), 'rolActivoId' => (int) $request->session()->get('sec_rol_activo_id'),
                'activeRoleLabel' => 'Administrador', 'userName' => 'Prueba', 'tema' => 'light', 'zonaHoraria' => null,
                'notifications' => [], 'menuBadges' => [], 'version' => 'prueba',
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

    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class]);
});

function afCuentaPanel(string $username, string $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => 'panel', 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert([
        'usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return SecUser::query()->findOrFail($id);
}

/** Cuenta de app (cliente u operador), sin rol: ninguna cuenta de app tiene rol (invariante 10 de CLAUDE.md). */
function afCuentaApp(string $username, string $tipoCuenta): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => $tipoCuenta, 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return SecUser::query()->findOrFail($id);
}

function afEntrar(object $prueba, SecUser $cuenta, string $rol = 'administrador'): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

it('la bandeja de soporte filtra por tipo de cuenta y un valor desconocido se ignora', function () {
    Ticket::query()->create([
        'usuario_id' => $this->cuentaCliente->id, 'tipo_cuenta' => 'cliente', 'app' => 'cliente', 'categoria' => 'consulta',
        'asunto' => 'Duda de cliente', 'detalle' => 'Una consulta cualquiera del cliente.', 'ultima_actividad_en' => now(),
    ]);
    Ticket::query()->create([
        'usuario_id' => $this->cuentaProveedor->id, 'tipo_cuenta' => 'proveedor', 'app' => 'operador', 'categoria' => 'consulta',
        'asunto' => 'Duda de operador', 'detalle' => 'Una consulta cualquiera del operador.', 'ultima_actividad_en' => now(),
    ]);

    afEntrar($this, $this->admin);

    $sinFiltro = $this->get('/panel/soporte')->assertOk();
    expect($sinFiltro['tickets'])->toHaveCount(2);

    $soloCliente = $this->get('/panel/soporte?tipo_cuenta=cliente')->assertOk();
    expect($soloCliente['tickets'])->toHaveCount(1)
        ->and($soloCliente['tickets'][0]->tipo_cuenta->value)->toBe('cliente');

    $soloProveedor = $this->get('/panel/soporte?tipo_cuenta=proveedor')->assertOk();
    expect($soloProveedor['tickets'])->toHaveCount(1)
        ->and($soloProveedor['tickets'][0]->tipo_cuenta->value)->toBe('proveedor');

    $desconocido = $this->get('/panel/soporte?tipo_cuenta=xyz')->assertOk();
    expect($desconocido['tickets'])->toHaveCount(2);
});

it('la cola de reclamos filtra por quién lo abrió y un valor desconocido se ignora', function () {
    Reclamo::query()->create([
        'solicitud_id' => 1, 'cliente_id' => 1, 'cliente_usuario_id' => $this->cuentaCliente->id, 'proveedor_id' => null,
        'abierta_por_rol' => 'cliente', 'abierta_por_usuario_id' => $this->cuentaCliente->id,
        'motivo' => 'cobertura_incompleta', 'detalle' => 'Quedaron franjas sin cubrir.', 'monto_en_reclamo' => '100.00',
    ]);
    Reclamo::query()->create([
        'solicitud_id' => 2, 'cliente_id' => 1, 'cliente_usuario_id' => $this->cuentaCliente->id, 'proveedor_id' => null,
        'abierta_por_rol' => 'proveedor', 'abierta_por_usuario_id' => $this->cuentaProveedor->id,
        'motivo' => 'cobro_pendiente', 'detalle' => 'El cliente no pagó el servicio.', 'monto_en_reclamo' => '200.00',
    ]);

    afEntrar($this, $this->admin);

    $sinFiltro = $this->get('/panel/reclamos')->assertOk();
    expect($sinFiltro['reclamos'])->toHaveCount(2);

    $soloCliente = $this->get('/panel/reclamos?abierta_por=cliente')->assertOk();
    expect($soloCliente['reclamos'])->toHaveCount(1)
        ->and($soloCliente['reclamos'][0]->abierta_por_rol->value)->toBe('cliente');

    $soloProveedor = $this->get('/panel/reclamos?abierta_por=proveedor')->assertOk();
    expect($soloProveedor['reclamos'])->toHaveCount(1)
        ->and($soloProveedor['reclamos'][0]->abierta_por_rol->value)->toBe('proveedor');

    $desconocido = $this->get('/panel/reclamos?abierta_por=xyz')->assertOk();
    expect($desconocido['reclamos'])->toHaveCount(2);
});

it('la cola de reportes del chat filtra por quién reportó y un valor desconocido se ignora', function () {
    Reporte::query()->create([
        'solicitud_id' => 1, 'reportante_usuario_id' => $this->cuentaCliente->id, 'reportante_rol' => 'cliente',
        'objeto' => 'conversacion', 'motivo' => 'otro', 'detalle' => 'Reporte del cliente.', 'clave_abierta' => 'conversacion:1',
    ]);
    Reporte::query()->create([
        'solicitud_id' => 2, 'reportante_usuario_id' => $this->cuentaProveedor->id, 'reportante_rol' => 'proveedor',
        'objeto' => 'conversacion', 'motivo' => 'otro', 'detalle' => 'Reporte del operador.', 'clave_abierta' => 'conversacion:2',
    ]);

    afEntrar($this, $this->admin);

    $sinFiltro = $this->get('/panel/reportes-chat')->assertOk();
    expect($sinFiltro['reportes'])->toHaveCount(2);

    $soloCliente = $this->get('/panel/reportes-chat?reportante_por=cliente')->assertOk();
    expect($soloCliente['reportes'])->toHaveCount(1)
        ->and($soloCliente['reportes'][0]->reportante_rol)->toBe('cliente');

    $soloProveedor = $this->get('/panel/reportes-chat?reportante_por=proveedor')->assertOk();
    expect($soloProveedor['reportes'])->toHaveCount(1)
        ->and($soloProveedor['reportes'][0]->reportante_rol)->toBe('proveedor');

    $desconocido = $this->get('/panel/reportes-chat?reportante_por=xyz')->assertOk();
    expect($desconocido['reportes'])->toHaveCount(2);
});
