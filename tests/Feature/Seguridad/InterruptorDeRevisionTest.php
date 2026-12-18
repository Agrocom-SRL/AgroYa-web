<?php

use App\Dominios\Seguridad\Aplicacion\CuentasDeRevision;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;

/*
 * El interruptor de las cuentas de revisión del panel (ADR 0097) se enciende y se apaga por HTTP y queda en
 * `plt_configuraciones` con el grupo `revision`. El CHECK de ese grupo solo existe en MariaDB: lo cubre
 * `bin/probar-esquema-mariadb`.
 */

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_plt_configuraciones_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table']);
    DB::table('plt_configuraciones')->delete();

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return $codigoPermiso === 'seguridad.cuenta_revision.gestionar';
        }

        public function cascara(Request $request): array
        {
            return [];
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
    $this->actingAs((new SecUser)->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@correo.test']), 'interno');
});

it('enciende y apaga el interruptor desde el panel y lo guarda en el grupo revision', function () {
    $this->post('/panel/configuracion/revision/interruptor', ['activas' => '1'])
        ->assertRedirect(route('panel.configuracion.index', ['grupo' => 'revision']));

    // El valor se guarda cifrado: se lee por el servicio.
    expect(app(CuentasDeRevision::class)->activas())->toBeTrue()
        ->and(DB::table('plt_configuraciones')->where('clave', CuentasDeRevision::CLAVE_INTERRUPTOR)->value('grupo'))->toBe('revision');

    $this->post('/panel/configuracion/revision/interruptor', ['activas' => '0'])->assertRedirect();

    expect(app(CuentasDeRevision::class)->activas())->toBeFalse();
});
