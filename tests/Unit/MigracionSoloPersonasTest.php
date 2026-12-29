<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0115: las tres migraciones 2027_02_24_* sobre datos viejos de cada tipo. El esquema se levanta como estaba antes
 * (con `razon_social`, `documento_fiscal`, `empresa` y `tipo`), se cargan las filas y recién ahí se migra.
 */

uses(TestCase::class);

function mspMigracion(string $nombre): object
{
    return require glob(database_path("migrations/2027_02_24_*_{$nombre}.php"))[0];
}

function mspMigrar(): void
{
    mspMigracion('renombra_razon_social_a_nombre')->up();
    mspMigracion('elimina_los_datos_de_empresa_de_los_usuarios')->up();
    mspMigracion('convierte_terceros_de_un_operador_en_independientes')->up();
}

beforeEach(function () {
    // Sin pasar por `Esquema` para las dos tablas: él ya les aplica las migraciones nuevas.
    Schema::disableForeignKeyConstraints();
    foreach (['create_sol_clientes_table', 'create_prv_proveedores_table', 'agrega_empresa_a_sol_clientes', 'agrega_empresa_a_prv_proveedores'] as $nombre) {
        (require glob(database_path("migrations/*_{$nombre}.php"))[0])->up();
    }
    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_personas_table', 'create_sec_usuarios_table', 'create_prv_operadores_table',
        'create_sec_datos_empresa_table', 'create_sec_datos_fiscales_table', 'unifica_datos_fiscales_en_datos_empresa', 'create_ntf_notificaciones_table', 'create_jobs_table', 'create_cache_table',
    ]);

    $ahora = now();
    $fechas = ['created_at' => $ahora, 'updated_at' => $ahora];

    // Cuentas 1 a 8: con persona salvo la 3 (sin persona) y la 8 (anonimizada).
    foreach ([1 => ['Ana', 'Rojas'], 2 => ['Beto', 'Suarez'], 4 => ['Dora', 'Paz'], 5 => ['Eva', 'Luna'], 6 => ['Fito', 'Vaca'], 7 => ['Gina', 'Roca']] as $id => [$nombres, $apellidos]) {
        DB::table('sec_personas')->insert(['id' => $id, 'nombres' => $nombres, 'apellidos' => $apellidos, 'documento_tipo' => 'ci', 'documento_numero' => "900{$id}", ...$fechas]);
    }
    foreach (range(1, 9) as $id) {
        DB::table('sec_usuarios')->insert(['id' => $id, 'name' => $id === 3 ? 'Carlos Sin Persona' : "Cuenta {$id}", 'username' => "u{$id}", 'password' => 'x', 'tipo_cuenta' => 'proveedor', 'persona_id' => in_array($id, [3, 8, 9], true) ? null : $id, ...$fechas]);
    }

    DB::table('sol_clientes')->insert([
        ['id' => 1, 'usuario_id' => 1, 'tipo' => 'persona', 'razon_social' => 'Nombre Viejo', 'documento_fiscal' => null, 'empresa' => 'Agro Andes', 'deleted_at' => null, ...$fechas],
        ['id' => 2, 'usuario_id' => 2, 'tipo' => 'empresa', 'razon_social' => 'Estancia Norte SRL', 'documento_fiscal' => '1029384027', 'empresa' => null, 'deleted_at' => null, ...$fechas],
        ['id' => 3, 'usuario_id' => 3, 'tipo' => 'persona', 'razon_social' => 'Carlos Sin Persona', 'documento_fiscal' => null, 'empresa' => null, 'deleted_at' => null, ...$fechas],
        ['id' => 4, 'usuario_id' => 8, 'tipo' => 'persona', 'razon_social' => __('seguridad.eliminacion.nombre_anonimo'), 'documento_fiscal' => null, 'empresa' => null, 'deleted_at' => $ahora, ...$fechas],
    ]);
    DB::table('prv_proveedores')->insert([
        ['id' => 1, 'usuario_titular_id' => 4, 'tipo' => 'tercero', 'razon_social' => 'Fumiga Uno SRL', 'documento_fiscal' => '5550001', ...$fechas],
        ['id' => 2, 'usuario_titular_id' => 5, 'tipo' => 'tercero', 'razon_social' => 'Fumiga Varios SRL', 'documento_fiscal' => '5550002', ...$fechas],
        ['id' => 3, 'usuario_titular_id' => 6, 'tipo' => 'tercero', 'razon_social' => 'Titular Distinto SRL', 'documento_fiscal' => '5550003', ...$fechas],
        ['id' => 4, 'usuario_titular_id' => null, 'tipo' => 'propio', 'razon_social' => 'Agrocom SRL', 'documento_fiscal' => '7770001', ...$fechas],
    ]);
    // 1: su titular es su único operador; 2: dos operadores; 3: un operador que no es el titular.
    foreach ([[1, 4], [2, 5], [2, 7], [3, 9]] as [$proveedor, $usuario]) {
        DB::table('prv_operadores')->insert(['proveedor_id' => $proveedor, 'usuario_id' => $usuario, ...$fechas]);
    }

    DB::table('sec_datos_empresa')->insert(['nombre' => 'Agrocom', 'rubro' => 'Drones', 'razon_social' => 'Agrocom SRL', 'nit' => '7770001', ...$fechas]);
    DB::table('plt_bitacoras')->insert(['tabla' => 'sol_clientes', 'registro_id' => 2, 'accion' => 'creado', 'despues' => json_encode(['razon_social' => 'Estancia Norte SRL', 'documento_fiscal' => '1029384027']), 'created_at' => $ahora]);
    DB::table('plt_bitacoras')->insert(['tabla' => 'sec_datos_empresa', 'registro_id' => 1, 'accion' => 'creado', 'despues' => json_encode(['razon_social' => 'Agrocom SRL', 'nit' => '7770001']), 'created_at' => $ahora]);
    DB::table('ntf_notificaciones')->insert(['usuario_id' => 1, 'tipo' => 'oferta_recibida', 'clave_evento' => 'x:1', 'parametros' => json_encode(['proveedor' => 'Fumiga Uno SRL']), 'recurso_tipo' => 'solicitud', 'recurso_id' => 1, ...$fechas]);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => 'Estancia Norte SRL', 'attempts' => 0, 'available_at' => 1, 'created_at' => 1]);
    DB::table('cache')->insert(['key' => 'k', 'value' => 'Fumiga Uno SRL', 'expiration' => 2000000000]);
});

/** Todo lo que hay en la base, como un solo texto. */
function mspVolcado(): string
{
    return collect(Schema::getTables())->map(fn (array $tabla): string => (string) DB::table($tabla['name'])->get()->toJson(JSON_UNESCAPED_UNICODE))->implode("\n");
}

it('rellena el nombre desde la persona o la cuenta, sin devolverle el suyo a la ficha anonimizada ni tocar la propia', function () {
    mspMigrar();

    expect(DB::table('sol_clientes')->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Ana Rojas', 'Beto Suarez', 'Carlos Sin Persona', __('seguridad.eliminacion.nombre_anonimo')])
        ->and(DB::table('prv_proveedores')->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Dora Paz', 'Eva Luna', 'Fito Vaca', 'Agrocom SRL']);
});

it('no deja en ninguna tabla un valor de empresa de los usuarios y conserva los de la titular', function () {
    mspMigrar();

    $volcado = mspVolcado();
    foreach (['Agro Andes', 'Estancia Norte', '1029384027', 'Fumiga', 'Titular Distinto', '5550001', '5550002', '5550003'] as $valor) {
        expect($volcado)->not->toContain($valor);
    }

    expect((array) DB::table('sec_datos_empresa')->first(['razon_social', 'nit']))->toBe(['razon_social' => 'Agrocom SRL', 'nit' => '7770001'])
        ->and(DB::table('plt_bitacoras')->where('tabla', 'sec_datos_empresa')->value('despues'))->toContain('Agrocom SRL')
        ->and(Schema::hasColumn('sol_clientes', 'tipo'))->toBeFalse()
        ->and(Schema::hasColumn('prv_proveedores', 'documento_fiscal'))->toBeFalse();
});

it('convierte solo el tercero cuyo único operador es su titular, y lista los demás', function () {
    mspMigrar();

    expect(DB::table('prv_proveedores')->orderBy('id')->pluck('tipo')->all())->toBe(['independiente', 'tercero', 'tercero', 'propio'])
        ->and(DB::table('prv_operadores')->count())->toBe(4);

    Artisan::call('proveedores:revisar-terceros');
    expect(Artisan::output())->toContain('Proveedor #2')->toContain('Proveedor #3')->toContain('Por revisar: 2.')->not->toContain('Proveedor #1 ');
});

it('se puede repetir tras un corte a mitad y después de terminar', function () {
    mspMigracion('renombra_razon_social_a_nombre')->up();
    Schema::table('sol_clientes', fn ($tabla) => $tabla->dropColumn('empresa'));

    mspMigrar();
    $antes = mspVolcado();
    mspMigrar();

    expect(mspVolcado())->toBe($antes);
});

it('down() recrea las columnas vacías y devuelve el nombre de la columna', function () {
    mspMigrar();

    mspMigracion('elimina_los_datos_de_empresa_de_los_usuarios')->down();
    mspMigracion('renombra_razon_social_a_nombre')->down();

    expect(Schema::hasColumns('sol_clientes', ['razon_social', 'documento_fiscal', 'empresa', 'tipo']))->toBeTrue()
        ->and(DB::table('sol_clientes')->whereNotNull('documento_fiscal')->count())->toBe(0)
        ->and(DB::table('prv_proveedores')->whereNotNull('empresa')->count())->toBe(0);
});
