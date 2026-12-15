<?php

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\AdminPlataformaSeeder;
use Database\Seeders\Catalogo\CatalogoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Vaciado único de la beta (migración 2027_01_13_100000): borra cuentas y datos de negocio, conserva catálogo y
 * configuración del panel, y deja solo `admin` / `0000` con el rol administrador.
 *
 * Migra la SQLite en memoria de la prueba sin envolverla en una transacción: SQLite no deja desactivar las claves
 * foráneas dentro de una, y la migración corre fuera de transacción como en el despliegue.
 */

it('borra las cuentas y los datos de negocio y deja solo admin con catálogo y configuración intactos', function () {
    $this->artisan('migrate')->assertSuccessful();
    $this->seed(CatalogoSeeder::class);
    $this->seed(AdminPlataformaSeeder::class);

    $rolAdministrador = DB::table('sec_roles')->where('name', 'administrador')->value('id');
    $cliente = SecUser::factory()->porCelular(TipoCuenta::Cliente)->create();

    Schema::disableForeignKeyConstraints();
    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => $cliente->id, 'tipo' => 'persona', 'razon_social' => 'Cliente Ana', 'telefono' => '70011122', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sol_terrenos')->insert(['id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote Norte', 'geometria' => '{"type":"Polygon","coordinates":[[[0,0],[0,1],[1,1],[0,0]]]}', 'hectareas' => '10.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sol_solicitudes_servicio')->insert([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '8.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente',
        'ventana_desde' => '2026-12-01', 'ventana_hasta' => '2026-12-10', 'urgente' => false, 'estado' => 'publicada',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('sec_tokens_dispositivo')->insert(['usuario_id' => $cliente->id, 'rol_id' => $rolAdministrador, 'uuid_dispositivo' => (string) Str::uuid(), 'token' => hash('sha256', 'x'), 'created_at' => now(), 'updated_at' => now()]);
    Schema::enableForeignKeyConstraints();

    DB::table('plt_configuraciones')->insert(['clave' => 'prueba.vaciado', 'valor' => 'se conserva', 'grupo' => 'general', 'created_by' => $cliente->id, 'created_at' => now(), 'updated_at' => now()]);

    $antes = [
        'sec_roles' => DB::table('sec_roles')->count(),
        'sec_permisos' => DB::table('sec_permisos')->count(),
        'sec_menus' => DB::table('sec_menus')->count(),
        'sol_departamentos' => DB::table('sol_departamentos')->count(),
        'sol_provincias' => DB::table('sol_provincias')->count(),
        'sol_cultivos' => DB::table('sol_cultivos')->count(),
        'ope_categorias_insumo' => DB::table('ope_categorias_insumo')->count(),
        'plt_configuraciones' => DB::table('plt_configuraciones')->count(),
    ];
    expect(array_filter($antes))->toHaveCount(count($antes));

    (include database_path('migrations/2027_01_13_100000_vacia_los_datos_de_la_beta.php'))->up();

    expect(DB::table('sol_solicitudes_servicio')->count())->toBe(0)
        ->and(DB::table('sol_clientes')->count())->toBe(0)
        ->and(DB::table('sol_terrenos')->count())->toBe(0)
        ->and(DB::table('sec_tokens_dispositivo')->count())->toBe(0);

    foreach ($antes as $tabla => $filas) {
        expect(DB::table($tabla)->count())->toBe($filas, $tabla);
    }
    expect(DB::table('plt_configuraciones')->where('clave', 'prueba.vaciado')->first())
        ->valor->toBe('se conserva')
        ->created_by->toBeNull();

    $usuarios = DB::table('sec_usuarios')->get();
    expect($usuarios)->toHaveCount(1)
        ->and($usuarios[0]->username)->toBe('admin')
        ->and(Hash::check('0000', $usuarios[0]->password))->toBeTrue()
        ->and(DB::table('sec_usuario_roles')->where('usuario_id', $usuarios[0]->id)->pluck('rol_id')->all())->toBe([$rolAdministrador])
        ->and(DB::table('prv_proveedores')->where('tipo', 'propio')->count())->toBe(1);
});
