<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\RegistroNoDisponible;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function panelDeAcciones(object $prueba, array $permisos, array $menu = [], bool $conMemoria = false): void
{
    app()->instance(AutorizacionPanelWeb::class, new class($permisos, $menu) implements AutorizacionPanelWeb
    {
        /** @param  list<string>  $permisos */
        public function __construct(private readonly array $permisos, private readonly array $menu) {}

        public function tienePermiso(Request $request, string $codigo): bool
        {
            return in_array($codigo, $this->permisos, true);
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/';
        }

        public function cascara(Request $request): array
        {
            return ['menu' => $this->menu, 'roles' => [], 'rolActivoId' => 1, 'activeRoleLabel' => 'Oficina', 'userName' => 'Oficina', 'tema' => 'light', 'notifications' => [], 'menuBadges' => [], 'version' => '1'];
        }
    });
    $oficina = SecUser::factory()->create();
    $prueba->withoutMiddleware([ResolverRolActivo::class, ExigirCambioDeContrasena::class, ...($conMemoria ? [] : [RecordarOrigenNavegacion::class])]);
    $prueba->actingAs($oficina, 'interno');
}

function cuentaParaAcciones(int $diasSinActividad = 1): Cliente
{
    $cuenta = SecUser::factory()->porCelular(TipoCuenta::Cliente)->create();
    DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['created_at' => now()->subDays(400), 'ultima_actividad_en' => now()->subDays($diasSinActividad)]);
    $id = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => $cuenta->id, 'tipo' => 'persona', 'razon_social' => "Cliente {$cuenta->id}", 'estado' => 'aprobado',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return Cliente::query()->findOrFail($id);
}

function administradorActuando(object $prueba, array $permisos): void
{
    panelDeAcciones($prueba, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver', ...$permisos]);
}

function estadoDe(Cliente $cliente): string
{
    return (string) DB::table('sol_clientes')->where('id', $cliente->id)->value('estado');
}

test('sin el permiso de cada acción el servidor la rechaza', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, []);

    foreach (['suspender', 'vetar', 'quitar-veto', 'renovar-veto', 'eliminar', 'escribir'] as $accion) {
        $this->post(route('panel.calificaciones.usuarios.'.$accion, $cliente->usuario_id), ['motivo' => 'Motivo', 'texto' => 'Hola'])->assertForbidden();
    }
    expect(DB::table('ind_acciones')->count())->toBe(0);
});

test('la suspensión con fecha se levanta sola una sola vez al cumplirse', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['solicitudes.cliente.suspender']);

    $this->post(route('panel.calificaciones.usuarios.suspender', $cliente->usuario_id), ['motivo' => 'Insultos', 'hasta' => now()->addDays(3)->toDateString()])
        ->assertSessionHasNoErrors();
    expect(estadoDe($cliente))->toBe('suspendido')->and(app(AccionesSobreCuenta::class)->reactivarVencidas())->toBe(0);

    $this->travel(4)->days();
    expect(app(AccionesSobreCuenta::class)->reactivarVencidas())->toBe(1)
        ->and(estadoDe($cliente))->toBe('aprobado')
        ->and(app(AccionesSobreCuenta::class)->reactivarVencidas())->toBe(0);
});

test('vetar impide registrar el mismo celular, guarda solo huellas y quitar el veto lo libera', function () {
    $cliente = cuentaParaAcciones();
    $telefono = (string) DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('telefono');
    administradorActuando($this, ['seguridad.cuenta.vetar']);
    $pagina = route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id);

    $this->post($pagina, ['motivo' => 'Fraude'])->assertSessionHasNoErrors();
    $this->post($pagina, ['motivo' => 'Fraude'])->assertSessionHasNoErrors();

    $vetos = app(VetosDeCuentas::class);
    expect(DB::table('sec_vetos')->count())->toBe(1)
        ->and((bool) DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('state'))->toBeFalse()
        ->and(DB::table('sec_veto_identificadores')->where('huella', 'like', '%'.substr($telefono, -8).'%')->exists())->toBeFalse()
        ->and($vetos->estaVetado($telefono, null, null, null))->toBeTrue();

    expect(fn () => app(RegistroCuentas::class)->crear('Otra Persona', null, null, null, TipoCuenta::Proveedor, [], $telefono))
        ->toThrow(RegistroNoDisponible::class);

    $this->post(route('panel.calificaciones.usuarios.quitar-veto', $cliente->usuario_id), ['motivo' => 'Error'])->assertSessionHasNoErrors();
    expect($vetos->estaVetado($telefono, null, null, null))->toBeFalse();
});

test('el veto cumplido a los cinco años borra sus huellas', function () {
    $cliente = cuentaParaAcciones();
    app(VetosDeCuentas::class)->vetar($cliente->usuario_id, 'Fraude', SecUser::factory()->create()->id);

    $this->travel(5)->years();
    $this->travel(1)->days();

    expect(app(VetosDeCuentas::class)->purgar())->toBe(1)
        ->and(DB::table('sec_veto_identificadores')->count())->toBe(0);
});

test('solo se elimina una cuenta inactiva, escribiendo su nombre, y no queda vetada', function () {
    $activa = cuentaParaAcciones(1);
    $inactiva = cuentaParaAcciones(390);
    $telefono = (string) DB::table('sec_usuarios')->where('id', $inactiva->usuario_id)->value('telefono');
    administradorActuando($this, ['seguridad.cuenta.eliminar']);
    $eliminar = fn (Cliente $c, string $nombre) => $this->post(route('panel.calificaciones.usuarios.eliminar', $c->usuario_id), ['motivo' => 'Sin uso', 'nombre' => $nombre]);

    $eliminar($activa, $activa->razon_social)->assertSessionHasErrors('estado');
    $eliminar($inactiva, 'Otro nombre')->assertSessionHasErrors('nombre');
    $eliminar($inactiva, $inactiva->razon_social)->assertRedirect(route('panel.calificaciones.usuarios'))->assertSessionHasNoErrors();

    expect(DB::table('sec_usuarios')->where('id', $inactiva->usuario_id)->value('telefono'))->toBeNull()
        ->and(DB::table('sec_eliminaciones')->where('usuario_id', $inactiva->usuario_id)->value('estado'))->toBe('ejecutada')
        ->and(app(VetosDeCuentas::class)->estaVetado($telefono, null, null, null))->toBeFalse();
});

test('el mensaje llega a la campana una sola vez, en texto plano y con tope', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['seguridad.cuenta.escribir']);
    $url = route('panel.calificaciones.usuarios.escribir', $cliente->usuario_id);
    $datos = ['texto' => '<b>Hola</b>, revisa tu cuenta', 'clave' => (string) Str::uuid()];

    $this->post($url, $datos)->assertSessionHasNoErrors();
    $this->post($url, $datos)->assertSessionHasNoErrors();
    $this->post($url, ['texto' => str_repeat('a', 501), 'clave' => (string) Str::uuid()])->assertSessionHasErrors('texto');

    expect(DB::table('ind_acciones')->where('accion', 'escribir')->pluck('texto')->all())->toBe(['Hola, revisa tu cuenta'])
        ->and(DB::table('ntf_notificaciones')->where('tipo', 'mensaje_del_administrador')->count())->toBe(1);
});

test('quitar el veto a una cuenta que ya estaba suspendida la deja suspendida', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['solicitudes.cliente.suspender', 'seguridad.cuenta.vetar']);
    $this->post(route('panel.calificaciones.usuarios.suspender', $cliente->usuario_id), ['motivo' => 'Insultos']);
    $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']);

    $this->post(route('panel.calificaciones.usuarios.quitar-veto', $cliente->usuario_id), ['motivo' => 'Error'])->assertSessionHasNoErrors();

    expect(estadoDe($cliente))->toBe('suspendido');
});

test('quitar el veto a una cuenta que estaba aprobada la devuelve aprobada', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['seguridad.cuenta.vetar']);
    $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']);
    expect(estadoDe($cliente))->toBe('suspendido');

    $this->post(route('panel.calificaciones.usuarios.quitar-veto', $cliente->usuario_id), ['motivo' => 'Error']);

    expect(estadoDe($cliente))->toBe('aprobado');
});

test('el veto de una cuenta eliminada se ve sin datos personales y se puede quitar', function () {
    $cliente = cuentaParaAcciones();
    $nombre = $cliente->razon_social;
    administradorActuando($this, ['seguridad.cuenta.vetar']);
    $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']);
    app(EliminacionPorAdministrador::class)->eliminar($cliente->usuario_id);

    $this->get(route('panel.calificaciones.usuarios', ['ver' => 'vetos']))->assertOk()->assertSee('Fraude')->assertDontSee($nombre);
    $this->post(route('panel.calificaciones.usuarios.quitar-veto', $cliente->usuario_id), ['motivo' => 'Error'])->assertSessionHasNoErrors();

    expect(app(VetosDeCuentas::class)->vigente($cliente->usuario_id))->toBeNull();
});

test('las huellas sobreviven al cambio de APP_KEY si la clave anterior se conserva', function () {
    $cliente = cuentaParaAcciones();
    $telefono = (string) DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('telefono');
    app(VetosDeCuentas::class)->vetar($cliente->usuario_id, 'Fraude', SecUser::factory()->create()->id);

    config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(str_repeat('n', 32))]);

    expect(app(VetosDeCuentas::class)->estaVetado($telefono, null, null, null))->toBeTrue();
});
