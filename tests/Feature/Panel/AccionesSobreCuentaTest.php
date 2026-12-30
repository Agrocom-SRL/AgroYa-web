<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Indicadores\Aplicacion\Indicadores;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Negociacion\Aplicacion\EliminacionDeNegociaciones;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\CuentaNoVigente;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\EliminacionRechazada;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\RegistroNoDisponible;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioApp;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioInterno;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Soporte\Aplicacion\AbrirTicket;
use App\Dominios\Soporte\Aplicacion\EliminacionDeSoporte;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

// El CI no compila los assets.
beforeEach(fn () => $this->withoutVite());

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
        'usuario_id' => $cuenta->id, 'nombre' => "Cliente {$cuenta->id}", 'estado' => 'aprobado',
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

    $eliminar($activa, $activa->nombre)->assertSessionHasErrors('estado');
    $eliminar($inactiva, 'Otro nombre')->assertSessionHasErrors('nombre');
    $eliminar($inactiva, $inactiva->nombre)->assertRedirect(route('panel.calificaciones.usuarios'))->assertSessionHasNoErrors();

    expect(DB::table('sec_usuarios')->where('id', $inactiva->usuario_id)->value('telefono'))->toBeNull()
        ->and(DB::table('sec_eliminaciones')->where('usuario_id', $inactiva->usuario_id)->value('estado'))->toBe('ejecutada')
        ->and(app(VetosDeCuentas::class)->estaVetado($telefono, null, null, null))->toBeFalse();
});

test('el mensaje llega a la campana una sola vez, en texto plano y con tope', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['seguridad.cuenta.escribir']);
    $url = route('panel.calificaciones.usuarios.escribir', $cliente->usuario_id);
    $datos = ['texto' => 'Hola, revisa tu cuenta', 'clave' => (string) Str::uuid()];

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
    $nombre = $cliente->nombre;
    administradorActuando($this, ['seguridad.cuenta.vetar']);
    $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']);
    app(EliminacionPorAdministrador::class)->eliminar($cliente->usuario_id);

    $this->get(route('panel.calificaciones.usuarios', ['ver' => 'vetos']))->assertOk()->assertSee(__('seguridad.eliminacion.motivo_borrado'))->assertSee('Cuenta eliminada')->assertDontSee('Fraude')->assertDontSee($nombre);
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

function tokenDeCorreo(string $app, string $correo): string
{
    $token = Str::random(40);
    SecVerificacionDeTelefono::query()->create([
        'uuid' => (string) Str::uuid(), 'telefono' => null, 'correo' => $correo, 'app' => $app, 'canal' => 'correo', 'intentos' => 0,
        'codigo_hash' => str_repeat('a', 64), 'vence_en' => now()->addMinutes(10), 'verificada_en' => now(),
        'token_hash' => TokensDeVerificacionDeTelefono::hash($token), 'token_vence_en' => now()->addMinutes(30),
    ]);

    return $token;
}

test('quitar el veto devuelve el acceso real a una cuenta sin usuario, en los cuatro estados previos', function (string $estado) {
    $cliente = cuentaParaAcciones();
    DB::table('sol_clientes')->where('id', $cliente->id)->update(['estado' => $estado]);
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['username' => null, 'email' => 'rosa@correo.test', 'email_verificado_en' => now()]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $cliente->usuario_id, 'rol_id' => SecRole::query()->firstOrCreate(['name' => 'cliente'], ['description' => 'Cliente'])->id, 'created_at' => now(), 'updated_at' => now()]);
    config(['verificacion.celular.activo' => true]);
    $entrar = function (): TestResponse {
        app('auth')->forgetGuards();

        return $this->postJson('/api/sesion/por-celular', ['app' => 'cliente', 'token_de_verificacion' => tokenDeCorreo('cliente', 'rosa@correo.test'), 'uuid_dispositivo' => (string) Str::uuid()]);
    };
    $admin = SecUser::factory()->create()->id;

    app(VetosDeCuentas::class)->vetar($cliente->usuario_id, 'Fraude', $admin);
    expect($entrar()->status())->not->toBe(200);

    app(VetosDeCuentas::class)->quitar($cliente->usuario_id, 'Error', $admin);
    $entrar()->assertOk();
})->with(['pendiente', 'aprobado', 'rechazado', 'suspendido']);

test('la reactivación programada pertenece a esa suspensión', function (string $cambio) {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['solicitudes.cliente.suspender', 'seguridad.cuenta.vetar']);
    $this->post(route('panel.calificaciones.usuarios.suspender', $cliente->usuario_id), ['motivo' => 'Insultos', 'hasta' => now()->addDays(3)->toDateString()]);
    $admin = SecUser::factory()->create()->id;
    $ficha = app(CambiarEstadoDeCliente::class);

    match ($cambio) {
        'rehabilitada y suspendida de nuevo' => [$ficha->reactivar($cliente->id, $admin), $ficha->suspender($cliente->id, 'Otra cosa', $admin)],
        'vetada y sin veto' => [
            $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']),
            $this->post(route('panel.calificaciones.usuarios.quitar-veto', $cliente->usuario_id), ['motivo' => 'Error']),
        ],
    };
    $this->travel(4)->days();

    expect(app(AccionesSobreCuenta::class)->reactivarVencidas())->toBe(0)->and(estadoDe($cliente))->toBe('suspendido');
})->with(['rehabilitada y suspendida de nuevo', 'vetada y sin veto']);

test('el veto se comprueba al escribir celular, correo o documento desde cualquier modelo', function () {
    $vetada = cuentaParaAcciones();
    DB::table('sec_usuarios')->where('id', $vetada->usuario_id)->update(['email' => 'vetada@correo.test']);
    $telefono = (string) DB::table('sec_usuarios')->where('id', $vetada->usuario_id)->value('telefono');
    app(VetosDeCuentas::class)->vetar($vetada->usuario_id, 'Fraude', SecUser::factory()->create()->id);
    $otra = SecUser::factory()->porCelular(TipoCuenta::Cliente)->create();

    foreach ([SecUser::class, SecUsuarioApp::class] as $modelo) {
        foreach (['email' => 'vetada@correo.test', 'telefono' => $telefono] as $columna => $valor) {
            expect(fn () => $modelo::query()->findOrFail($otra->id)->forceFill([$columna => $valor])->save())->toThrow(RegistroNoDisponible::class);
        }
    }
    $interna = SecUser::factory()->create();
    expect(fn () => SecUsuarioInterno::query()->findOrFail($interna->id)->forceFill(['email' => 'vetada@correo.test'])->save())->toThrow(RegistroNoDisponible::class);
});

test('el documento de una persona vetada tampoco se puede escribir', function () {
    $cliente = cuentaParaAcciones();
    $persona = SecPersona::query()->create(['nombres' => 'Ana', 'apellidos' => 'Paz', 'documento_tipo' => 'ci', 'documento_numero' => '1234567']);
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['persona_id' => $persona->id]);
    app(VetosDeCuentas::class)->vetar($cliente->usuario_id, 'Fraude', SecUser::factory()->create()->id);
    $otra = SecPersona::query()->create(['nombres' => 'Luz', 'apellidos' => 'Paz', 'documento_tipo' => 'ci', 'documento_numero' => '7654321']);

    expect(fn () => $otra->forceFill(['documento_numero' => '01.234.567 SC'])->save())->toThrow(RegistroNoDisponible::class);
});

test('ninguna consulta escribe celular, correo o documento saltándose los modelos', function () {
    $hallados = [];
    foreach (File::allFiles(app_path()) as $archivo) {
        $codigo = $archivo->getContents();
        if (preg_match('/(DB::table\(\'sec_(usuarios|personas)\'\)[^;]*->(update|insert|upsert)\w*\(\s*\[[^\]]*\'(email|telefono|documento_numero)\')|(saveQuietly|withoutEvents)/s', $codigo) === 1) {
            $hallados[] = $archivo->getFilename();
        }
    }

    // Borra datos al anonimizar; las otras dos solo lo nombran en un comentario o guardan el último uso del dispositivo.
    expect(array_values(array_diff($hallados, ['AnonimizarCuentaDeSeguridad.php', 'ModoSoloLectura.php', 'SeguridadServiceProvider.php'])))->toBe([]);
});

test('la huella reconoce el mismo documento o correo escrito de otra forma, pero no a otra persona', function () {
    $cliente = cuentaParaAcciones();
    $persona = SecPersona::query()->create(['nombres' => 'Ana', 'apellidos' => 'Paz', 'documento_tipo' => 'ci', 'documento_numero' => '1234567']);
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['persona_id' => $persona->id, 'email' => 'ana.paz+agro@gmail.com']);
    $vetos = app(VetosDeCuentas::class);
    $vetos->vetar($cliente->usuario_id, 'Fraude', SecUser::factory()->create()->id);

    $extendidos = [];
    foreach (['SC', 'SCZ', 'LP', 'LPZ', 'CB', 'CBB', 'CBBA', 'OR', 'ORU', 'PT', 'PTS', 'PSI', 'TJ', 'TJA', 'CH', 'CHQ', 'BE', 'BEN', 'PD', 'PND', 'PAN'] as $extension) {
        array_push($extendidos, "1234567 {$extension}", "1234567-{$extension}", "1234567{$extension}");
    }
    foreach (['1234567', '1.234.567 CB', '01234567', ...$extendidos] as $numero) {
        expect($vetos->estaVetado(null, null, 'ci', $numero))->toBeTrue($numero);
    }
    expect($vetos->estaVetado(null, null, 'ci', '1234567-1A'))->toBeFalse()
        ->and($vetos->estaVetado(null, 'AnaPaz@gmail.com', null, null))->toBeTrue()
        ->and($vetos->estaVetado(null, 'anapaz+x@gmail.com', null, null))->toBeTrue()
        ->and($vetos->estaVetado(null, 'anapaz@otro.test', null, null))->toBeFalse();
});

test('los rechazos por veto cuentan por quien intenta: ni los alias ni la IP los reinician, y no alcanzan a otra persona', function () {
    config(['verificacion.celular.activo' => true]);
    RateLimiter::for('registro-publico', fn () => Limit::none());
    SecRole::query()->firstOrCreate(['name' => 'cliente'], ['description' => 'Cliente']);
    $vetada = cuentaParaAcciones();
    $telefono = (string) DB::table('sec_usuarios')->where('id', $vetada->usuario_id)->value('telefono');
    app(VetosDeCuentas::class)->vetar($vetada->usuario_id, 'Fraude', SecUser::factory()->create()->id);
    $registrar = function (string $correo, string $celular, string $ip, string $documento): TestResponse {
        app('auth')->forgetGuards();

        return $this->postJson('/api/clientes/registro-por-celular', [
            'token_de_verificacion' => tokenDeCorreo('cliente', $correo), 'telefono' => $celular, 'nombre' => 'Rosa', 'apellido' => 'Paz',
            'documento_identidad' => ['numero' => $documento], 'mayor_de_edad' => true, 'uuid_dispositivo' => (string) Str::uuid(),
            'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'), 'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        ], ['X-Forwarded-For' => $ip]);
    };

    $rechazo = $registrar('curioso@gmail.com', $telefono, '10.0.0.1', '1111111')->assertStatus(422)->assertJsonMissingPath('codigo');
    expect($rechazo->json('message'))->toBe('No pudimos completar tu registro. Escríbenos a Soporte');
    $registrar('cu.rioso+1@gmail.com', $telefono, '10.0.0.2', '2222222')->assertStatus(422);
    $registrar('curioso+2@gmail.com', $telefono, '10.0.0.3', '3333333')->assertStatus(422);
    // Agotados sus intentos, un número libre recibe la misma respuesta.
    $registrar('c.urioso+3@gmail.com', '70000999', '10.0.0.4', '4444444')->assertStatus(422)->assertExactJson($rechazo->json());

    // Otra persona, desde la misma IP y sin datos vetados, se registra.
    $registrar('limpia@correo.test', '70000888', '10.0.0.1', '5555555')->assertSuccessful();
});

test('a la oficina se le avisa que el dato es de una cuenta vetada', function () {
    $vetada = cuentaParaAcciones();
    $telefono = (string) DB::table('sec_usuarios')->where('id', $vetada->usuario_id)->value('telefono');
    app(VetosDeCuentas::class)->vetar($vetada->usuario_id, 'Fraude', SecUser::factory()->create()->id);
    administradorActuando($this, []);

    expect(fn () => app(VetosDeCuentas::class)->exigirLibre($telefono, null, null, null))->toThrow(RegistroNoDisponible::class, 'cuenta vetada');
});

test('quitar el veto a una cuenta eliminada solo libera las huellas', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['seguridad.cuenta.vetar']);
    $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']);
    app(EliminacionPorAdministrador::class)->eliminar($cliente->usuario_id);
    $antes = estadoDe($cliente);

    $this->post(route('panel.calificaciones.usuarios.quitar-veto', $cliente->usuario_id), ['motivo' => 'Error'])->assertSessionHasNoErrors();

    expect(estadoDe($cliente))->toBe($antes)
        ->and((bool) DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('state'))->toBeFalse()
        ->and(DB::table('sec_veto_identificadores')->count())->toBe(0);
});

test('no se elimina desde el panel con un ticket de soporte abierto, pero la propia persona sigue pudiendo', function () {
    $cliente = cuentaParaAcciones(390);
    administradorActuando($this, ['seguridad.cuenta.eliminar']);
    DB::table((new Ticket)->getTable())->insert(['usuario_id' => $cliente->usuario_id, 'app' => 'cliente', 'categoria' => 'otro', 'asunto' => 'Ayuda', 'detalle' => 'Detalle', 'estado' => 'abierto', 'ultima_actividad_en' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $this->post(route('panel.calificaciones.usuarios.eliminar', $cliente->usuario_id), ['motivo' => 'Sin uso', 'nombre' => $cliente->nombre])->assertSessionHasErrors('estado');
    expect(fn () => app(EliminacionPorAdministrador::class)->eliminar($cliente->usuario_id))->toThrow(EliminacionRechazada::class)
        ->and(app(EliminacionDeSoporte::class)->impedimentos($cliente->usuario_id))->toBe([])
        ->and(DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('telefono'))->not->toBeNull();
});

test('el mensaje se guarda tal cual, no va a una vetada y tiene tope por hora', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['seguridad.cuenta.escribir', 'seguridad.cuenta.vetar']);
    $enviar = fn (string $texto) => $this->post(route('panel.calificaciones.usuarios.escribir', $cliente->usuario_id), ['texto' => $texto, 'clave' => (string) Str::uuid()]);

    $enviar('Hola <3')->assertSessionHasNoErrors();
    $enviar('   ')->assertSessionHasErrors('texto');
    foreach (range(2, 5) as $i) {
        $enviar("Mensaje {$i}")->assertSessionHasNoErrors();
    }
    $enviar('Sexto')->assertSessionHasErrors('estado');
    expect(DB::table('ind_acciones')->where('accion', 'escribir')->orderBy('id')->value('texto'))->toBe('Hola <3');

    $this->travel(2)->hours();
    $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']);
    $enviar('Hola')->assertSessionHasErrors('estado');
});

test('la suspensión exige una fecha posterior a hoy en La Paz', function () {
    $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC')); // 9 de marzo, 22:00 en La Paz
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['solicitudes.cliente.suspender']);

    $this->post(route('panel.calificaciones.usuarios.suspender', $cliente->usuario_id), ['motivo' => 'Insultos', 'hasta' => '2027-03-10'])->assertSessionHasNoErrors();
});

test('la lista de vetos muestra el nombre de la cuenta viva y su tipo, sin guardarlos en el veto', function () {
    $cliente = cuentaParaAcciones();
    administradorActuando($this, ['seguridad.cuenta.vetar']);
    $this->post(route('panel.calificaciones.usuarios.vetar', $cliente->usuario_id), ['motivo' => 'Fraude']);

    $this->get(route('panel.calificaciones.usuarios', ['ver' => 'vetos']))->assertOk()->assertSee($cliente->nombre)->assertDontSee('N.º');
    expect(json_encode(DB::table('sec_vetos')->get()))->not->toContain($cliente->nombre);
});

test('el aviso de que no se puede eliminar solo aparece en una cuenta inactiva con algo que lo impide', function () {
    $activa = cuentaParaAcciones(1);
    $inactiva = cuentaParaAcciones(390);
    DB::table((new Ticket)->getTable())->insert(['usuario_id' => $inactiva->usuario_id, 'app' => 'cliente', 'categoria' => 'otro', 'asunto' => 'Ayuda', 'detalle' => 'Detalle', 'estado' => 'abierto', 'ultima_actividad_en' => now(), 'created_at' => now(), 'updated_at' => now()]);
    administradorActuando($this, ['seguridad.cuenta.eliminar']);

    $this->get(route('panel.calificaciones.usuarios.show', $activa->usuario_id))->assertOk()->assertDontSee('Todavía no se puede eliminar');
    $this->get(route('panel.calificaciones.usuarios.show', $inactiva->usuario_id))->assertOk()
        ->assertSee('Todavía no se puede eliminar')->assertSee('ticket de soporte abierto')->assertDontSee('cuenta-eliminar-modal');
});

test('publicar y escribir a soporte no se cuelan si la cuenta se vetó después de autenticarse', function () {
    $cliente = cuentaParaAcciones();
    app(VetosDeCuentas::class)->vetar($cliente->usuario_id, 'Fraude', SecUser::factory()->create()->id);

    expect(fn () => app(AbrirTicket::class)->ejecutar($cliente->usuario_id, 'consulta', 'Ayuda', 'No puedo entrar desde ayer por la tarde'))
        ->toThrow(CuentaNoVigente::class)
        ->and(DB::table('sop_tickets')->count())->toBe(0);

    foreach (['Solicitudes/Aplicacion/CrearSolicitud', 'Solicitudes/Aplicacion/PublicarSolicitud', 'Solicitudes/Aplicacion/RepublicarSolicitud', 'Soporte/Aplicacion/AbrirTicket', 'Soporte/Aplicacion/AgregarMensajeDeTicket', 'Soporte/Aplicacion/ReabrirTicket'] as $caso) {
        expect(File::get(app_path("Dominios/{$caso}.php")))->toContain('$this->cuentas->bloquear([$usuarioId]);');
    }
});

test('ofertar, contraofertar y aceptar bloquean las cuentas antes que la solicitud y exigen que sigan habilitadas', function () {
    $uno = SecUser::factory()->porCelular(TipoCuenta::Cliente)->create();
    $otro = SecUser::factory()->porCelular(TipoCuenta::Proveedor)->create();
    $cuentas = app(CuentasVigentes::class);
    DB::transaction(fn () => $cuentas->bloquear([$otro->id, $uno->id]));

    DB::table('sec_usuarios')->where('id', $otro->id)->update(['state' => false]);
    expect(fn () => DB::transaction(fn () => $cuentas->bloquear([$uno->id, $otro->id])))->toThrow(CuentaNoVigente::class);

    $codigo = File::get(app_path('Dominios/Negociacion/Aplicacion/Negociar.php'));
    expect(preg_match_all('/DB::transaction\(function \(\) use \([^)]*\$trato\): Oferta \{\s+\$this->cuentas->bloquear\(\$trato\);/', $codigo))->toBe(3);
});

test('no se elimina desde el panel con una solicitud abierta, y dice cuál', function (string $estado) {
    $cliente = cuentaParaAcciones(390);
    // RefreshDatabase deshace la transacción: la clave diferida no llega a comprobarse.
    DB::statement('PRAGMA defer_foreign_keys = ON');
    $solicitud = solicitudMinima($cliente->id, $estado);

    expect(app(EliminacionPorAdministrador::class)->impedimentos($cliente->usuario_id))->toContain('solicitud_abierta:#'.$solicitud)
        ->and(AccionesSobreCuenta::explicar('solicitud_abierta:#'.$solicitud))->toContain('#'.$solicitud)
        ->and(app(EliminacionDeCliente::class)->impedimentos($cliente->usuario_id))->toBe([]);
})->with(['abierta', 'con_ofertas']);

function filaMinima(string $tabla): array
{
    $datos = [];
    foreach (Schema::getColumns($tabla) as $columna) {
        if ($columna['nullable'] || $columna['default'] !== null || $columna['auto_increment'] || ! empty($columna['generation'])) {
            continue;
        }
        $tipo = strtolower($columna['type_name']);
        $datos[$columna['name']] = match (true) {
            str_contains($tipo, 'int'), str_contains($tipo, 'numeric'), str_contains($tipo, 'decimal') => 1,
            str_contains($tipo, 'date'), str_contains($tipo, 'time') => now(),
            default => 'x',
        };
    }

    return $datos;
}

function solicitudMinima(int $cliente, string $estado): int
{
    return DB::table('sol_solicitudes_servicio')->insertGetId([...filaMinima('sol_solicitudes_servicio'), 'cliente_id' => $cliente, 'estado' => $estado]);
}

test('no se elimina desde el panel con una oferta vigente, y dice en cuál solicitud', function () {
    $usuario = SecUser::factory()->porCelular(TipoCuenta::Proveedor)->create();
    $this->mock(LecturaProveedores::class)->shouldReceive('proveedorDeLaCuenta')->with($usuario->id)
        ->andReturn(new DatosProveedor(77, $usuario->id, 'independiente', 'Fumi', 'aprobado'));
    DB::statement('PRAGMA defer_foreign_keys = ON');
    $tabla = (new Oferta)->getTable();
    DB::table($tabla)->insert([...filaMinima($tabla), 'solicitud_id' => 4321, 'proveedor_id' => 77, 'estado' => 'vigente']);

    expect(app(EliminacionDeNegociaciones::class)->impedimentosDeOficina($usuario->id))->toBe(['oferta_vigente:#4321'])
        ->and(AccionesSobreCuenta::explicar('oferta_vigente:#4321'))->toContain('#4321')
        ->and(app(EliminacionDeNegociaciones::class)->impedimentos($usuario->id))->toBe([]);
});

test('la cifra «Vetado» y su lista salen de los vetos, no de la posición calculada', function () {
    $cliente = cuentaParaAcciones();
    $otro = cuentaParaAcciones();
    DB::table('ind_posiciones')->updateOrInsert(['usuario_id' => $otro->usuario_id], ['tipo' => 'cliente', 'posicion' => -100, 'nivel' => 'vetado', 'calculado_en' => now()]);
    app(VetosDeCuentas::class)->vetar($cliente->usuario_id, 'Fraude', SecUser::factory()->create()->id);

    expect(app(Indicadores::class)->resumen()['cliente']['vetado'])->toBe(1)
        ->and(app(VetosDeCuentas::class)->vigentes(20, 'cliente')->total())->toBe(1)
        ->and(app(VetosDeCuentas::class)->vigentes(20, 'proveedor')->total())->toBe(0);
});

test('solo se elimina tras 365 días de calendario de La Paz sin actividad, y dice cuánto falta', function (int $dias, int $faltan) {
    // 01:00 UTC: en La Paz todavía es el día anterior.
    $this->travelTo(Carbon::parse('2027-03-10 01:00:00', 'UTC'));
    $cliente = cuentaParaAcciones();
    $ultima = Carbon::parse('2027-03-09 23:30:00', 'America/La_Paz')->subDays($dias)->utc();
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['created_at' => $ultima, 'ultima_actividad_en' => $ultima]);
    $sujeto = new SujetoDelIndicador($cliente->usuario_id, 'cliente', $cliente->id);

    expect(app(AccionesSobreCuenta::class)->impedimentosParaEliminar($sujeto))->toBe($faltan > 0 ? ["falta_plazo:{$faltan}"] : []);
})->with([[364, 1], [365, 0], [366, 0]]);

test('sin ninguna actividad el plazo cuenta desde el registro, y por la dirección directa se rechaza antes', function () {
    $cliente = cuentaParaAcciones();
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['created_at' => now()->subDays(100), 'ultima_actividad_en' => null]);
    administradorActuando($this, ['seguridad.cuenta.eliminar']);

    $this->post(route('panel.calificaciones.usuarios.eliminar', $cliente->usuario_id), ['motivo' => 'Sin uso', 'nombre' => $cliente->nombre])
        ->assertSessionHasErrors(['estado' => __('indicadores.rechazo.falta_plazo', ['cual' => 265])]);
    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertOk()->assertDontSee('cuenta-eliminar-modal')->assertDontSee('Todavía no se puede eliminar');
});
