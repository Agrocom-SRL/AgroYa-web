<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;

/*
 * Cuentas › Propiedades (ADR 0096, F7): `GET /panel/cuentas/propiedades` (listado con filtro por
 * departamento, provincia y cliente), `GET /panel/cuentas/propiedades/{terreno}` (ficha de solo
 * lectura con el cliente dueño, las fotos y las solicitudes) y `GET …/fotos/{foto}/archivo` (la
 * foto, desde el disco privado). Gateado por `solicitudes.propiedad.ver`. Contra el esquema real
 * (SQLite en memoria); la autorización del panel se sustituye por una que concede los permisos
 * de la prueba.
 */

/** @var list<string> permisos que concede la autorización de la prueba */
function propPermisos(?array $nuevos = null): array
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
    // Nunca un `withoutMiddleware()` a secas: tira abajo `SubstituteBindings`, la que resuelve
    // `Terreno $terreno` en `PropiedadesController::show()`, y la ficha recibiría un modelo
    // vacío (sin existir) en vez del real. Se desactivan solo las que molestan a la prueba.
    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class, ExigirCambioDeContrasena::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sol_clientes_table',
        ...Ubicaciones::migraciones(),
        'create_sol_terreno_fotos_table',
    ]);
    Ubicaciones::sembrar();

    foreach (['sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, propPermisos(), true);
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

    propPermisos(['solicitudes.propiedad.ver']);
    $this->actingAs((new SecUser)->forceFill(['id' => 950, 'name' => 'Oficina']), 'interno');
});

function propCliente(string $razonSocial, string $telefono): int
{
    return DB::table('sol_clientes')->insertGetId([
        'usuario_id' => random_int(1000, 999999), 'tipo' => 'persona', 'razon_social' => $razonSocial, 'telefono' => $telefono,
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function propTerreno(int $clienteId, array $terreno = []): int
{
    return DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $clienteId, 'nombre' => 'La Esperanza', 'hectareas' => '45.5000', 'cultivo' => 'Soya',
        'acceso_dificil' => false, 'latitud' => '-17.7800000', 'longitud' => '-63.1800000',
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'municipio' => 'Warnes',
        'created_at' => now(), 'updated_at' => now(),
        ...$terreno,
    ]);
}

function propFoto(int $terrenoId, string $archivo = 'terrenos/1/fotos/foto.jpg'): int
{
    return DB::table('sol_terreno_fotos')->insertGetId([
        'terreno_id' => $terrenoId, 'archivo' => $archivo, 'hash' => str_repeat('a', 64), 'bytes' => 10,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('sin el permiso de ver propiedades, el listado y la ficha responden 403', function () {
    propPermisos([]);
    $clienteId = propCliente('Agro San Rafael', '70012345');
    $terrenoId = propTerreno($clienteId);

    $this->get('/panel/cuentas/propiedades')->assertForbidden();
    $this->get("/panel/cuentas/propiedades/{$terrenoId}")->assertForbidden();
});

test('el listado muestra las propiedades con su cliente, filtra por departamento y por cliente', function () {
    $clienteId = propCliente('Agro San Rafael', '70012345');
    $otroClienteId = propCliente('Finca Don Oscar', '70012346');
    propTerreno($clienteId, ['nombre' => 'La Esperanza']);
    propTerreno($otroClienteId, ['nombre' => 'La Loma', 'departamento_codigo' => '03', 'provincia_codigo' => '0301', 'municipio' => 'Cercado']);

    $this->get('/panel/cuentas/propiedades')
        ->assertOk()
        ->assertSee('La Esperanza')
        ->assertSee('Agro San Rafael')
        ->assertSee('La Loma')
        ->assertSee('Finca Don Oscar');

    $this->get('/panel/cuentas/propiedades?departamento='.Ubicaciones::DEPARTAMENTO)
        ->assertOk()
        ->assertSee('La Esperanza')
        ->assertDontSee('La Loma');

    $this->get("/panel/cuentas/propiedades?cliente={$clienteId}")
        ->assertOk()
        ->assertSee('La Esperanza')
        ->assertDontSee('La Loma')
        ->assertSee(__('solicitudes.propiedades.filtro_cliente_titulo', ['cliente' => 'Agro San Rafael']));
});

test('un id de cliente ajeno en el filtro se ignora en silencio, sin romper el listado', function () {
    $clienteId = propCliente('Agro San Rafael', '70012345');
    propTerreno($clienteId, ['nombre' => 'La Esperanza']);

    $this->get('/panel/cuentas/propiedades?cliente=999999')
        ->assertOk()
        ->assertSee('La Esperanza')
        ->assertDontSee(__('solicitudes.propiedades.filtro_cliente_quitar'));
});

test('la ficha muestra los datos del terreno, el cliente dueño y sus fotos y solicitudes', function () {
    $clienteId = propCliente('Agro San Rafael', '70012345');
    $terrenoId = propTerreno($clienteId);
    propFoto($terrenoId);
    DB::table('sol_solicitudes_servicio')->insert([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terrenoId,
        'tipo_aplicacion' => 'herbicida', 'hectareas_solicitadas' => '40.0000', 'cultivo' => 'Soya',
        'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'tipo_insumo' => 'liquido',
        'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 1, 'limpieza' => 'limpio',
        'estado' => 'abierta', 'monto_estimado' => '600.00', 'publicada_en' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get("/panel/cuentas/propiedades/{$terrenoId}")
        ->assertOk()
        ->assertSee('La Esperanza')
        ->assertSee('Agro San Rafael')
        ->assertSee('Warnes')
        ->assertDontSee(__('solicitudes.propiedades.fotos_vacio'))
        ->assertDontSee(__('solicitudes.propiedades.solicitudes_vacio'));
});

test('una propiedad que no existe responde 404', function () {
    $this->get('/panel/cuentas/propiedades/999999')->assertNotFound();
});

test('sirve la foto del terreno desde el disco privado, con permiso, y 404 sin archivo real', function () {
    Storage::fake((string) config('medios.disco', 'local'));

    $clienteId = propCliente('Agro San Rafael', '70012345');
    $terrenoId = propTerreno($clienteId);
    $ruta = "terrenos/{$terrenoId}/fotos/real.jpg";
    $fotoId = propFoto($terrenoId, $ruta);
    $fotoSinArchivoId = propFoto($terrenoId, "terrenos/{$terrenoId}/fotos/no-existe.jpg");

    Storage::disk((string) config('medios.disco', 'local'))->put($ruta, 'contenido-de-prueba');

    $this->get("/panel/cuentas/propiedades/fotos/{$fotoId}/archivo")->assertOk();
    $this->get("/panel/cuentas/propiedades/fotos/{$fotoSinArchivoId}/archivo")->assertNotFound();
    $this->get('/panel/cuentas/propiedades/fotos/999999/archivo')->assertNotFound();
});

test('servir una foto sin el permiso responde 403', function () {
    propPermisos([]);

    $this->get('/panel/cuentas/propiedades/fotos/1/archivo')->assertForbidden();
});
