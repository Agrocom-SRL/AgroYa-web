<?php

use App\Dominios\Seguridad\Aplicacion\InformeCuentasSinTelefono;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Esquema;

/*
 * Informe del panel de las cuentas de las apps que impedirían encender la entrada por celular (P1 del ADR 0082):
 * sin teléfono, teléfono sin verificar y conflicto (mismo teléfono en dos cuentas del mismo tipo). Solo lectura,
 * excluye las cuentas del panel y las dadas de baja, y exige `seguridad.configuracion.ver`.
 */

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_sol_clientes_table',
        'create_prv_proveedores_table',
    ]);
    DB::table('sec_usuarios')->delete();

    // El índice único lo impide hoy; el informe existe para los duplicados que quedaron de antes de él.
    Schema::table('sec_usuarios', fn ($tabla) => $tabla->dropUnique('sec_usuarios_telefono_tipo_cuenta_activo_unique'));

    $this->permiso = true;
    $prueba = $this;
    app()->instance(AutorizacionPanelWeb::class, new class($prueba) implements AutorizacionPanelWeb
    {
        public function __construct(private object $prueba) {}

        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return $this->prueba->permiso && $codigoPermiso === 'seguridad.configuracion.ver';
        }

        public function cascara(Request $request): array
        {
            return ['tema' => 'light', 'menu' => [], 'roles' => [], 'rolActivoId' => 1, 'activeRoleLabel' => 'Administrador', 'userName' => 'Admin', 'zonaHoraria' => null, 'notifications' => [], 'menuBadges' => [], 'version' => 'prueba'];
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

    app()->setLocale('es');
    $this->withoutVite();
    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => 999, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');
});

function cuentaDeApp(string $username, string $tipo, ?string $telefono, ?string $verificado = '2026-01-01 00:00:00', ?string $baja = null): int
{
    return DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => 'x', 'tipo_cuenta' => $tipo,
        'telefono' => $telefono, 'telefono_verificado_en' => $telefono === null ? null : $verificado,
        'deleted_at' => $baja, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('cuenta los tres problemas y excluye las cuentas del panel, las dadas de baja y las sanas', function () {
    cuentaDeApp('sin_tel', 'cliente', null);
    cuentaDeApp('sin_ver', 'cliente', '+59170000001', null);
    cuentaDeApp('dup_a', 'proveedor', '+59170000002');
    cuentaDeApp('dup_b', 'proveedor', '+59170000002');
    cuentaDeApp('sana', 'cliente', '+59170000003');
    cuentaDeApp('del_panel', 'panel', null);
    cuentaDeApp('de_baja', 'cliente', null, baja: '2026-02-01 00:00:00');
    // El mismo teléfono en otro tipo de cuenta no es conflicto.
    cuentaDeApp('otro_tipo', 'cliente', '+59170000002');

    $informe = app(InformeCuentasSinTelefono::class)->ejecutar();

    expect($informe['resumen']['cliente'])->toMatchArray(['total' => 4, 'sin_telefono' => 1, 'sin_verificar' => 1, 'conflicto' => 0, 'con_problemas' => 2])
        ->and($informe['resumen']['proveedor'])->toMatchArray(['total' => 2, 'sin_telefono' => 0, 'sin_verificar' => 0, 'conflicto' => 2, 'con_problemas' => 2])
        ->and($informe['cuentas']->pluck('username')->all())->toBe(['sin_tel', 'sin_ver', 'dup_a', 'dup_b']);

    $respuesta = $this->get('/panel/informe-cuentas-sin-telefono');
    $respuesta->assertOk()->assertSee('Cuentas sin teléfono verificado')->assertSee('Teléfono repetido')
        ->assertDontSee('Del_panel')->assertDontSee('Sana');
});

it('filtra por problema', function () {
    cuentaDeApp('sin_tel', 'cliente', null);
    cuentaDeApp('sin_ver', 'cliente', '+59170000001', null);

    $this->get('/panel/informe-cuentas-sin-telefono?problema=sin_verificar')
        ->assertOk()->assertSee('Sin_ver')->assertDontSee('Sin_tel');
});

it('muestra el estado vacío cuando no hay cuentas con problemas', function () {
    cuentaDeApp('sana', 'cliente', '+59170000003');

    $this->get('/panel/informe-cuentas-sin-telefono')->assertOk()->assertSee('No hay cuentas con problemas');
});

it('responde 403 sin el permiso', function () {
    $this->permiso = false;

    $this->get('/panel/informe-cuentas-sin-telefono')->assertForbidden();
});
