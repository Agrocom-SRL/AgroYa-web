<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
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
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Soporte\Aplicacion\EliminacionDeSoporte;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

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

    foreach (['1234567', '1234567 SC', '1234567-LP', '1.234.567 CB', '01234567', '1234567SC'] as $numero) {
        expect($vetos->estaVetado(null, null, 'ci', $numero))->toBeTrue($numero);
    }
    expect($vetos->estaVetado(null, null, 'ci', '1234567-1A'))->toBeFalse()
        ->and($vetos->estaVetado(null, 'AnaPaz@gmail.com', null, null))->toBeTrue()
        ->and($vetos->estaVetado(null, 'anapaz+x@gmail.com', null, null))->toBeTrue()
        ->and($vetos->estaVetado(null, 'anapaz@otro.test', null, null))->toBeFalse();
});

test('el rechazo por veto es neutro, sin código, y tras pocos intentos ya no informa nada', function () {
    $vetada = cuentaParaAcciones();
    $telefono = (string) DB::table('sec_usuarios')->where('id', $vetada->usuario_id)->value('telefono');
    app(VetosDeCuentas::class)->vetar($vetada->usuario_id, 'Fraude', SecUser::factory()->create()->id);
    Route::post('/api/prueba-veto', fn () => app(VetosDeCuentas::class)->exigirLibre((string) request('telefono'), 'yo@correo.test', null, null) ?? response()->json([]));

    $rechazo = $this->postJson('/api/prueba-veto', ['telefono' => $telefono])->assertStatus(422)->assertJsonMissingPath('codigo');
    expect($rechazo->json('message'))->toBe('No pudimos completar tu registro. Escríbenos a Soporte');
    $this->postJson('/api/prueba-veto', ['telefono' => $telefono])->assertStatus(422);
    $this->postJson('/api/prueba-veto', ['telefono' => $telefono])->assertStatus(422);

    // Agotados los intentos, un número libre recibe exactamente la misma respuesta.
    $this->postJson('/api/prueba-veto', ['telefono' => '+59170000999'])->assertStatus(422)->assertExactJson($rechazo->json());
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

    $this->post(route('panel.calificaciones.usuarios.eliminar', $cliente->usuario_id), ['motivo' => 'Sin uso', 'nombre' => $cliente->razon_social])->assertSessionHasErrors('estado');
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
