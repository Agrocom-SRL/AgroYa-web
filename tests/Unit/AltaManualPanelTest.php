<?php

use App\Dominios\Compartido\Aplicacion\SeparacionDeFunciones;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Dominio\TipoCliente;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ViewErrorBag;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Alta a mano en el panel (clientes, proveedores, operadores y drones): reutiliza los casos de uso del
 * registro de la app, deja al proveedor, operador y dron `pendientes`, guarda a quien los cargó y esa
 * persona no puede aprobarlos. Contra el ESQUEMA REAL (SQLite en memoria); la autorización del
 * panel se reemplaza por una que concede los permisos de la prueba.
 */

uses(TestCase::class);

const ADMIN_OFICINA = 900;

/** @var list<string> permisos que concede la autorización de la prueba */
function permisosDeLaPrueba(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_personas_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_usuario_roles_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'crea_sec_contactos_referencia',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
    ]);

    foreach (['flo_equipos', 'flo_drones', 'prv_operadores', 'prv_proveedores', 'sec_contactos_referencia', 'sol_clientes', 'sec_usuario_roles', 'sec_usuarios', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }
    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    Event::fake([ProveedorRegistrado::class]);

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, permisosDeLaPrueba(), true);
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

    permisosDeLaPrueba(['solicitudes.cliente.crear', 'proveedores.proveedor.crear', 'proveedores.operador.crear', 'flota.dron.crear']);

    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => ADMIN_OFICINA, 'name' => 'Oficina']), 'interno');
});

/** @return array<string, mixed> */
function clienteDelPanel(array $cambios = []): array
{
    // Igual que el alta de la app (ADR 0096): nombre y apellido por separado, sin tipo, razón
    // social ni NIT; la empresa de referencia es siempre opcional.
    $d = ['nombre' => 'Luis', 'apellido' => 'Antelo', 'telefono' => '72288410', ...$cambios];

    // El correo es obligatorio en el alta (ADR 0089, enmienda del 2026-12-17): uno distinto por celular.
    return ['email' => 'c'.preg_replace('/\D/', '', (string) $d['telefono']).'@example.com', ...$d];
}

/** @return array<string, mixed> */
function proveedorDelPanel(array $cambios = []): array
{
    $d = [
        'tipo' => 'independiente', 'telefono' => '70011223',
        'nombres' => 'Rodrigo', 'apellidos' => 'Suárez', 'documento_identidad' => '123456', 'mayor_de_edad' => '1',
        ...$cambios,
    ];

    return ['email' => 'c'.preg_replace('/\D/', '', (string) $d['telefono']).'@example.com', ...$d];
}

test('registrar un cliente con empresa de referencia y contactos guarda la empresa, los contactos, el principal elegido y a quien lo cargó', function () {
    $respuesta = $this->post('/panel/cuentas/clientes', clienteDelPanel([
        'empresa' => 'San Rafael SRL',
        'contactos' => [
            ['nombre' => 'Rosa Condori', 'telefono' => '76543210', 'cargo' => 'Gerente'],
            ['nombre' => '', 'telefono' => '', 'cargo' => ''],
            ['nombre' => 'Mario Suárez', 'telefono' => '71234567', 'cargo' => ''],
        ],
        'contacto_principal' => '2',
    ]));

    $cliente = DB::table('sol_clientes')->first();
    $respuesta->assertRedirect(route('panel.cuentas.clientes.show', $cliente->id));

    expect($cliente->tipo)->toBe('persona')
        ->and($cliente->empresa)->toBe('San Rafael SRL')
        ->and($cliente->estado)->toBe('pendiente')
        ->and((int) $cliente->created_by)->toBe(ADMIN_OFICINA)
        ->and(DB::table('sec_contactos_referencia')->count())->toBe(2)
        ->and(DB::table('sec_contactos_referencia')->orderBy('id')->pluck('nombre')->all())->toContain('Mario Suárez');
});

test('un cliente se registra sin empresa ni contactos, y un tipo que aún llegue del cliente se ignora', function () {
    // «tipo» ya no es un campo del formulario (ADR 0096): si algo lo manda, el servidor lo ignora y fija persona.
    $this->post('/panel/cuentas/clientes', clienteDelPanel(['tipo' => 'empresa']))->assertRedirect();

    $cliente = DB::table('sol_clientes')->first();
    expect($cliente->tipo)->toBe('persona')
        ->and($cliente->empresa)->toBeNull()
        ->and(DB::table('sec_contactos_referencia')->count())->toBe(0);
});

test('un cliente persona se registra sin contactos y comparte las reglas de cuenta del registro público', function () {
    $this->post('/panel/cuentas/clientes', clienteDelPanel())->assertRedirect();

    $cliente = DB::table('sol_clientes')->first();
    expect(DB::table('sol_clientes')->count())->toBe(1)
        ->and(DB::table('sec_contactos_referencia')->count())->toBe(0)
        ->and($cliente->razon_social)->toBe('Luis Antelo')
        ->and($cliente->empresa)->toBeNull();
});

test('el cliente se registra sin usuario ni contraseña, con el celular en E.164, e ignora los que aún lleguen', function () {
    $this->post('/panel/cuentas/clientes', clienteDelPanel(['username' => 'luis.antelo', 'password' => 'Clave1234']))->assertRedirect();

    $cuenta = DB::table('sec_usuarios')->first();
    expect($cuenta->telefono)->toBe('+59172288410')
        ->and($cuenta->username)->toBeNull()
        ->and($cuenta->password)->toBeNull()
        ->and($cuenta->tipo_cuenta)->toBe('cliente');
});

test('el cliente no se registra desde el panel sin celular o con uno que no es válido', function () {
    $sinCelular = clienteDelPanel();
    unset($sinCelular['telefono']);

    $this->postJson('/panel/cuentas/clientes', $sinCelular)->assertJsonValidationErrors('telefono');
    $this->postJson('/panel/cuentas/clientes', clienteDelPanel(['telefono' => '12']))->assertJsonValidationErrors('telefono');

    expect(DB::table('sec_usuarios')->count())->toBe(0);
});

test('un celular que ya tiene cuenta de cliente no abre otra desde el panel', function () {
    $this->post('/panel/cuentas/clientes', clienteDelPanel())->assertRedirect();

    $this->from('/panel/cuentas/clientes/crear')->post('/panel/cuentas/clientes', clienteDelPanel(['nombre' => 'Otra', 'apellido' => 'Persona', 'telefono' => '+591 72288410']))
        ->assertRedirect('/panel/cuentas/clientes/crear');

    expect(session('errors')->first('estado'))->toBe(__('solicitudes.clientes.ya_registrado'))
        ->and(session('errors')->first('telefono'))->toBe(__('solicitudes.clientes.ya_registrado'));

    expect(DB::table('sec_usuarios')->count())->toBe(1)->and(DB::table('sol_clientes')->count())->toBe(1);
});

test('el proveedor se registra sin usuario ni contraseña, con el celular en E.164, e ignora los que aún lleguen', function () {
    $this->post('/panel/cuentas/proveedores', proveedorDelPanel(['username' => 'rodrigo.suarez', 'password' => 'Clave1234']))->assertRedirect();

    $cuenta = DB::table('sec_usuarios')->first();
    expect($cuenta->telefono)->toBe('+59170011223')
        ->and($cuenta->username)->toBeNull()
        ->and($cuenta->password)->toBeNull()
        ->and($cuenta->tipo_cuenta)->toBe('proveedor');
});

test('el proveedor no se registra desde el panel sin celular o con uno que no es válido', function () {
    $sinCelular = proveedorDelPanel();
    unset($sinCelular['telefono']);

    $this->postJson('/panel/cuentas/proveedores', $sinCelular)->assertJsonValidationErrors('telefono');
    $this->postJson('/panel/cuentas/proveedores', proveedorDelPanel(['telefono' => '12']))->assertJsonValidationErrors('telefono');

    expect(DB::table('sec_usuarios')->count())->toBe(0);
});

test('un celular que ya tiene cuenta de proveedor no abre otra desde el panel', function () {
    $this->post('/panel/cuentas/proveedores', proveedorDelPanel())->assertRedirect();

    $this->from('/panel/cuentas/proveedores/crear')->post('/panel/cuentas/proveedores', proveedorDelPanel(['email' => 'otro@example.com', 'documento_fiscal' => '9900', 'documento_identidad' => '654321']))
        ->assertRedirect('/panel/cuentas/proveedores/crear');

    expect(session('errors')->first('estado'))->toBe(__('proveedores.alta_manual.ya_registrado'))
        ->and(session('errors')->first('telefono'))->toBe(__('proveedores.alta_manual.ya_registrado'));

    expect(DB::table('sec_usuarios')->count())->toBe(1)->and(DB::table('prv_proveedores')->count())->toBe(1);
});

test('sin el permiso de crear, el alta a mano responde 403', function () {
    permisosDeLaPrueba(['solicitudes.cliente.ver']);

    $this->post('/panel/cuentas/clientes', clienteDelPanel())->assertForbidden();
    $this->post('/panel/cuentas/proveedores', proveedorDelPanel())->assertForbidden();
    $this->post('/panel/cuentas/drones', [])->assertForbidden();

    expect(DB::table('sol_clientes')->count())->toBe(0);
});

test('un proveedor independiente queda pendiente con su operador, igual que desde la app, y quien lo cargó puede aprobarlo pero no su titular', function () {
    $this->post('/panel/cuentas/proveedores', proveedorDelPanel())->assertRedirect();

    $proveedor = DB::table('prv_proveedores')->first();
    $operador = DB::table('prv_operadores')->first();

    expect($proveedor->estado)->toBe('pendiente')
        ->and((int) $proveedor->created_by)->toBe(ADMIN_OFICINA)
        ->and($operador->estado)->toBe('pendiente')
        ->and((int) $operador->created_by)->toBe(ADMIN_OFICINA)
        ->and(DB::table('sec_usuario_roles')->count())->toBe(2);

    // ADR 0046 punto 20: quien lo cargó pasa la separación de funciones (lo que siga, documentos incluidos, no se
    // ejercita acá: este esquema no trae ver_documentos). La cuenta titular, en cambio, nunca se aprueba a sí misma.
    $deQuienLoCargo = null;
    try {
        app(ResolverAprobacion::class)->ejecutar(TipoSujeto::Proveedor, $proveedor->id, AccionAprobacion::Aprobar, ADMIN_OFICINA);
    } catch (Throwable $excepcion) {
        $deQuienLoCargo = $excepcion;
    }
    expect($deQuienLoCargo)->not->toBeInstanceOf(AprobacionPropia::class);
    expect(fn () => app(ResolverAprobacion::class)->ejecutar(TipoSujeto::Proveedor, $proveedor->id, AccionAprobacion::Aprobar, (int) $proveedor->usuario_titular_id))
        ->toThrow(AprobacionPropia::class);
    expect(DB::table('prv_proveedores')->value('estado'))->toBe('pendiente');
});

test('la separación de funciones solo frena a quien registró y se puede apagar', function () {
    expect(fn () => SeparacionDeFunciones::exigir(AccionAprobacion::Aprobar, 5, 5))->toThrow(AprobacionPropia::class);

    SeparacionDeFunciones::exigir(AccionAprobacion::Aprobar, 5, 6);
    SeparacionDeFunciones::exigir(AccionAprobacion::Rechazar, 5, 5);
    SeparacionDeFunciones::exigir(AccionAprobacion::Aprobar, null, 5);

    config(['proveedores.separar_funciones' => false]);
    SeparacionDeFunciones::exigir(AccionAprobacion::Aprobar, 5, 5);
    expect(true)->toBeTrue();
});

test('un proveedor independiente se registra sin licencia ni categoría (ADR 0101)', function () {
    $this->post('/panel/cuentas/proveedores', proveedorDelPanel())->assertRedirect();

    expect(DB::table('prv_proveedores')->count())->toBe(1)
        ->and(DB::table('prv_operadores')->count())->toBe(1);
});

test('el dron se registra pendiente para un operador solo con marca, modelo y capacidad', function () {
    $this->post('/panel/cuentas/proveedores', proveedorDelPanel())->assertRedirect();
    $proveedorId = DB::table('prv_proveedores')->value('id');
    $operadorId = DB::table('prv_operadores')->value('id');
    // Lo que el dron ya no tiene (ADR 0090) se ignora si todavía llega.
    $dron = ['operador_id' => $operadorId, 'marca' => 'DJI', 'modelo' => 'T40', 'capacidad_tanque_l' => '40', 'numero_serie' => 'SN-001', 'anio' => 2024, 'ancho_pasada_m' => '9'];

    $this->post('/panel/cuentas/drones', $dron)->assertRedirect()->assertSessionHasNoErrors();
    $fila = DB::table('flo_drones')->first();
    expect($fila->estado)->toBe('pendiente')
        ->and((int) $fila->created_by)->toBe(ADMIN_OFICINA)
        ->and((int) $fila->dueno_proveedor_id)->toBe((int) $proveedorId)
        ->and($fila->marca)->toBe('DJI')
        ->and(property_exists($fila, 'numero_serie'))->toBeFalse()
        ->and(property_exists($fila, 'anio'))->toBeFalse()
        ->and(property_exists($fila, 'ancho_pasada_m'))->toBeFalse();
});

test('los formularios de alta de cliente y de proveedor piden el celular y ya no piden usuario ni contraseña', function () {
    $formularios = [
        view('solicitudes::pages.clientes._formulario', ['tipos' => TipoCliente::cases(), 'filasDeContacto' => 3, 'errors' => new ViewErrorBag]),
        view('proveedores::pages.proveedores._formulario', ['tipos' => TipoProveedor::registrables(), 'errors' => new ViewErrorBag]),
    ];

    foreach ($formularios as $formulario) {
        expect($html = $formulario->render())->toContain('name="telefono"')
            ->and($html)->not->toContain('name="username"')
            ->and($html)->not->toContain('name="password"');
    }
});

test('el administrador recibe los permisos de alta de clientes, proveedores y operadores', function () {
    $permisos = (new ReflectionClassConstant(SeguridadSeeder::class, 'PERMISOS'))->getValue();
    $deApp = array_merge(...array_values((array) config('permisos_app', [])));

    foreach (['solicitudes.cliente.crear', 'proveedores.proveedor.crear', 'proveedores.operador.crear'] as $codigo) {
        // El administrador recibe todo el catálogo del panel salvo los permisos que ejercen las cuentas de app.
        expect($permisos)->toHaveKey($codigo)->and($deApp)->not->toContain($codigo);
    }
});

test('el mismo número de contacto escrito de dos formas marca el error en el campo de su fila y no registra nada', function () {
    $respuesta = $this->post('/panel/cuentas/clientes', clienteDelPanel(['contactos' => [
        ['nombre' => 'Rosa', 'telefono' => '76543210'],
        ['nombre' => '', 'telefono' => ''],
        ['nombre' => 'Mario', 'telefono' => '+591 76543210'],
    ]]))->assertRedirect();

    expect(array_keys($respuesta->exception->errors()))->toBe(['contactos.0.telefono', 'contactos.2.telefono'])
        ->and(DB::table('sol_clientes')->count())->toBe(0);
});
