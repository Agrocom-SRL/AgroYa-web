<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0115: las migraciones 2027_02_24_* sobre datos viejos de cada tipo. El esquema se levanta como estaba antes
 * (con `razon_social`, `documento_fiscal`, `empresa` y `tipo`), se cargan las filas y recién ahí se migra.
 */

uses(TestCase::class);

function mspMigracion(string $nombre): object
{
    return require glob(database_path("migrations/2027_02_24_*_{$nombre}.php"))[0];
}

const MSP_PASOS = [
    'renombra_razon_social_a_nombre',
    'redacta_los_datos_de_empresa_de_la_bitacora',
    'rellena_el_nombre_con_el_de_la_persona',
    'actualiza_los_avisos_con_el_nombre_de_la_persona',
    'elimina_los_datos_de_empresa_de_los_usuarios',
    'convierte_terceros_de_un_operador_en_independientes',
];

/** Corre las primeras `$hasta` migraciones, en orden. */
function mspMigrar(int $hasta = 6): void
{
    foreach (array_slice(MSP_PASOS, 0, $hasta) as $paso) {
        mspMigracion($paso)->up();
    }
}

beforeEach(function () {
    $this->travelTo('2026-12-29 10:00:00');
    // Sin pasar por `Esquema` para las dos tablas: él ya les aplica las migraciones nuevas.
    Schema::disableForeignKeyConstraints();
    foreach (['create_sol_clientes_table', 'create_prv_proveedores_table', 'agrega_empresa_a_sol_clientes', 'agrega_empresa_a_prv_proveedores'] as $nombre) {
        (require glob(database_path("migrations/*_{$nombre}.php"))[0])->up();
    }
    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_personas_table', 'create_sec_usuarios_table', 'create_prv_operadores_table',
        'create_sec_datos_empresa_table', 'create_sec_datos_fiscales_table', 'unifica_datos_fiscales_en_datos_empresa', 'create_ntf_notificaciones_table', 'create_jobs_table', 'create_cache_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas', 'create_flo_drones_table', 'create_sol_solicitudes_servicio_table', 'create_cal_calificaciones_table', 'create_cal_penalizaciones_table',
    ]);

    $ahora = now();
    $fechas = ['created_at' => $ahora, 'updated_at' => $ahora];

    // Cuentas 1 a 8: con persona salvo la 3 (sin persona) y la 8 (anonimizada).
    foreach ([1 => ['Ana', 'Rojas'], 2 => ['Beto', 'Suarez'], 4 => ['Dora', 'Paz'], 5 => ['Eva', 'Luna'], 6 => ['Fito', 'Vaca'], 7 => ['Gina', 'Roca']] as $id => [$nombres, $apellidos]) {
        DB::table('sec_personas')->insert(['id' => $id, 'nombres' => $nombres, 'apellidos' => $apellidos, 'documento_tipo' => 'ci', 'documento_numero' => "900{$id}", ...$fechas]);
    }
    foreach (range(1, 9) as $id) {
        DB::table('sec_usuarios')->insert(['id' => $id, 'name' => [2 => 'Estancia Norte SRL', 3 => 'Carlos Sin Persona'][$id] ?? "Cuenta {$id}", 'username' => "u{$id}", 'password' => 'x', 'tipo_cuenta' => 'proveedor', 'persona_id' => in_array($id, [3, 8, 9], true) ? null : $id, ...$fechas]);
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
    mspFila('neg_ofertas', ['id' => 1, 'proveedor_id' => 1, 'solicitud_id' => 1]);
    mspFila('sol_solicitudes_servicio', ['id' => 1, 'cliente_id' => 1]);
    mspFila('flo_drones', ['id' => 1, 'dueno_proveedor_id' => 1, 'operador_proveedor_id' => 1, 'modelo' => 'Agras T40']);
    mspFila('cal_calificaciones', ['id' => 1, 'solicitud_id' => 1, 'proveedor_id' => 2]);
    mspFila('cal_penalizaciones', ['id' => 1, 'proveedor_id' => 2]);
    mspAviso(1, 'oferta_recibida', 'oferta_recibida:1', ['proveedor' => 'Fumiga Uno SRL'], 'solicitud', 1);
    mspAviso(2, 'calificacion_reportada', 'calificacion_reportada:1', ['proveedor' => 'Fumiga Varios SRL'], 'solicitud', 1);
    mspAviso(3, 'cliente_registrado', 'cliente_registrado:2', ['nombre' => 'Estancia Norte SRL'], 'cliente', 2);
    mspAviso(4, 'sujeto_aprobado', 'sujeto_aprobado:proveedor-1:1', ['nombre' => 'Fumiga Uno SRL', 'motivo' => 'Revisado Fumiga Uno SRL'], 'proveedor', 1);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => 'Estancia Norte SRL', 'attempts' => 0, 'available_at' => 1, 'created_at' => 1]);
    DB::table('cache')->insert(['key' => 'k', 'value' => 'Fumiga Uno SRL', 'expiration' => 2000000000]);
});

/** Una fila con lo mínimo: lo obligatorio que falte se rellena con un valor neutro. */
function mspFila(string $tabla, array $datos): void
{
    Schema::disableForeignKeyConstraints();
    foreach (Schema::getColumns($tabla) as $columna) {
        if (! isset($datos[$columna['name']]) && ! $columna['nullable'] && $columna['default'] === null && ! $columna['auto_increment'] && ($columna['generation'] ?? null) === null) {
            $datos[$columna['name']] = preg_match('/date|time/', $columna['type_name']) ? '2026-12-29 10:00:00' : 1;
        }
    }
    DB::table($tabla)->insert($datos);
}

/** @param  array<string, mixed>  $parametros */
function mspAviso(int $id, string $tipo, string $clave, array $parametros, string $recurso, int $recursoId): void
{
    mspFila('ntf_notificaciones', ['id' => $id, 'usuario_id' => 1, 'tipo' => $tipo, 'clave_evento' => $clave, 'parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE), 'recurso_tipo' => $recurso, 'recurso_id' => $recursoId]);
}

/** @return array<string, string> todo lo que hay en cada tabla. */
function mspVolcado(): array
{
    return collect(Schema::getTables())->mapWithKeys(fn (array $tabla): array => [$tabla['name'] => (string) DB::table($tabla['name'])->get()->toJson(JSON_UNESCAPED_UNICODE)])->all();
}

/** Las filas que no son del cliente 2 (la ficha que carga el valor peligroso). */
function mspAjenas(): array
{
    return [
        DB::table('plt_bitacoras')->where('tabla', '!=', 'sol_clientes')->orderBy('id')->get()->toJson(),
        DB::table('sol_clientes')->where('id', '!=', 2)->orderBy('id')->get(['id', 'usuario_id'])->toJson(),
        DB::table('sec_usuarios')->where('id', '!=', 2)->orderBy('id')->get()->toJson(),
        DB::table('sec_datos_empresa')->get()->toJson(),
        DB::table('sec_personas')->orderBy('id')->get()->toJson(),
        DB::table('ntf_notificaciones')->where('id', 9)->get()->toJson(),
        DB::table('jobs')->get()->toJson(),
        DB::table('cache')->get()->toJson(),
    ];
}

it('un valor de empresa que coincide con un texto ajeno no altera ninguna fila ajena', function (string $razonSocial, ?string $documento) {
    DB::table('sol_clientes')->where('id', 2)->update(['razon_social' => $razonSocial, 'documento_fiscal' => $documento]);
    $ajeno = ['cultivo' => 'Soya', 'quien' => 'Cliente', 'app' => 'AgroYa', 'dep' => 'Santa Cruz', 'persona' => 'Ana Rojas', 'ci' => '7654321', 'telefono' => '70000001', 'monto' => 12345.5, 'id' => 1234, 'fecha' => '2027-01-05', 'anio' => 2026, 'nombre' => 'Carla Soto'];
    mspFila('plt_bitacoras', ['tabla' => 'sol_solicitudes', 'registro_id' => 1234, 'accion' => 'editar', 'despues' => json_encode($ajeno)]);
    mspAviso(9, 'otro', 'otro:1', $ajeno, 'solicitud', 1);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => json_encode($ajeno), 'attempts' => 0, 'available_at' => 1, 'created_at' => 1]);
    DB::table('cache')->insert(['key' => 'codigo:70000001', 'value' => json_encode($ajeno), 'expiration' => 2000000000]);
    mspMigracion('renombra_razon_social_a_nombre')->up();
    $antes = mspAjenas();

    mspMigrar();

    expect(mspAjenas())->toBe($antes)
        ->and(DB::table('sol_clientes')->where('id', 2)->value('nombre'))->toBe('Beto Suarez');
})->with([
    'Soya' => ['Soya', null],
    'Cliente' => ['Cliente', null],
    'AgroYa' => ['AgroYa', null],
    'departamento' => ['Santa Cruz', null],
    'nombre de otra persona' => ['Ana Rojas', null],
    'NIT igual a un CI' => ['Carla Soto', '7654321'],
    'NIT igual a un teléfono' => ['Carla Soto', '70000001'],
    'NIT 1234' => ['Carla Soto', '1234'],
    'NIT 2027' => ['Carla Soto', '2027'],
    'NIT 2026' => ['Carla Soto', '2026'],
    'clave JSON' => ['nombre', null],
    'vacío' => ['', null],
]);

it('rellena el nombre desde la persona o la cuenta, sin devolverle el suyo a la ficha anonimizada ni tocar la propia', function () {
    mspMigrar();

    expect(DB::table('sol_clientes')->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Ana Rojas', 'Beto Suarez', 'Carlos Sin Persona', __('seguridad.eliminacion.nombre_anonimo')])
        ->and(DB::table('prv_proveedores')->orderBy('id')->pluck('nombre')->all())
        ->toBe(['Dora Paz', 'Eva Luna', 'Fito Vaca', 'Agrocom SRL']);
});

it('quita los datos de empresa de la ficha, su bitácora, la cuenta y los avisos, y conserva los de la titular', function () {
    mspMigrar();

    $avisos = DB::table('ntf_notificaciones')->orderBy('id')->pluck('parametros')->map(fn (string $p): array => json_decode($p, true))->all();

    expect(DB::table('plt_bitacoras')->where('tabla', 'sol_clientes')->value('despues'))->not->toContain('Estancia')->not->toContain('1029384027')
        ->and(DB::table('sec_usuarios')->where('id', 2)->value('name'))->toBe('Beto Suarez')
        ->and($avisos)->toBe([
            ['proveedor' => 'Dora Paz'],
            ['proveedor' => 'Cuenta 7'],
            ['nombre' => 'Beto Suarez'],
            // El `motivo` es texto libre ya escrito: no se toca.
            ['nombre' => 'Dora Paz', 'motivo' => 'Revisado Fumiga Uno SRL'],
        ])
        // La cola se deja terminar antes de desplegar y la caché no guarda fichas: no se tocan.
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('cache')->count())->toBe(1)
        ->and((array) DB::table('sec_datos_empresa')->first(['razon_social', 'nit']))->toBe(['razon_social' => 'Agrocom SRL', 'nit' => '7770001'])
        ->and(DB::table('plt_bitacoras')->where('tabla', 'sec_datos_empresa')->value('despues'))->toContain('Agrocom SRL')
        ->and(Schema::hasColumn('sol_clientes', 'tipo'))->toBeFalse()
        ->and(Schema::hasColumn('prv_proveedores', 'documento_fiscal'))->toBeFalse();
});

it('redacta `name` en la bitácora solo de las cuentas que se llamaban como la razón social', function () {
    foreach ([2, 1] as $cuenta) {
        mspFila('plt_bitacoras', ['tabla' => 'sec_usuarios', 'registro_id' => $cuenta, 'accion' => 'editar', 'despues' => json_encode(['name' => 'Estancia Norte SRL', 'email' => 'a@b.test'])]);
    }

    mspMigrar();

    $de = fn (int $cuenta): array => json_decode((string) DB::table('plt_bitacoras')->where('tabla', 'sec_usuarios')->where('registro_id', $cuenta)->value('despues'), true);

    expect($de(2))->toBe(['name' => '[eliminado]', 'email' => 'a@b.test'])
        ->and($de(1))->toBe(['name' => 'Estancia Norte SRL', 'email' => 'a@b.test']);
});

it('conserva drones, ofertas, trabajos, calificaciones y penalizaciones tal como estaban', function () {
    $tablas = ['flo_drones', 'neg_ofertas', 'sol_solicitudes_servicio', 'cal_calificaciones', 'cal_penalizaciones', 'prv_operadores'];
    $antes = array_intersect_key(mspVolcado(), array_flip($tablas));

    mspMigrar();

    expect(array_intersect_key(mspVolcado(), array_flip($tablas)))->toBe($antes);
});

it('convierte solo el tercero cuyo único operador es su titular, y lista los demás', function () {
    mspMigrar();

    expect(DB::table('prv_proveedores')->orderBy('id')->pluck('tipo')->all())->toBe(['independiente', 'tercero', 'tercero', 'propio'])
        ->and(DB::table('prv_operadores')->count())->toBe(4);

    Artisan::call('proveedores:revisar-terceros');
    expect(Artisan::output())->toContain('Proveedor #2')->toContain('Proveedor #3')->toContain('Por revisar: 2.')->not->toContain('Proveedor #1 ');
});

it('tras un corte en cualquier paso, repetirlo todo da el mismo resultado', function (int $hasta) {
    mspMigrar($hasta);
    // Sin registro en `migrations`, el despliegue vuelve a correr los pasos ya hechos.
    mspMigrar();
    $despues = mspVolcado();
    mspMigrar();

    expect(mspVolcado())->toBe($despues)
        ->and(DB::table('sol_clientes')->orderBy('id')->pluck('nombre')->all())->toBe(['Ana Rojas', 'Beto Suarez', 'Carlos Sin Persona', __('seguridad.eliminacion.nombre_anonimo')])
        ->and(DB::table('prv_proveedores')->orderBy('id')->pluck('nombre')->all())->toBe(['Dora Paz', 'Eva Luna', 'Fito Vaca', 'Agrocom SRL'])
        ->and(DB::table('sec_usuarios')->where('id', 2)->value('name'))->toBe('Beto Suarez');
})->with([1, 2, 3, 4, 5, 6]);

it('tras un corte con las columnas a medio eliminar, repetirlo termina', function () {
    mspMigracion('renombra_razon_social_a_nombre')->up();
    Schema::table('sol_clientes', fn ($tabla) => $tabla->dropColumn('empresa'));

    mspMigrar();

    expect(Schema::hasColumn('sol_clientes', 'tipo'))->toBeFalse()->and(DB::table('sol_clientes')->where('id', 1)->value('nombre'))->toBe('Ana Rojas');
});

it('lista las fichas sin persona, sin inventarles un nombre', function () {
    mspMigrar();

    Artisan::call('clientes:revisar-nombres');
    expect(Artisan::output())->toContain('Cliente #3')->toContain('Nombres por revisar: 1.');
});

it('migra cinco mil fichas y veinte mil filas de bitácora en menos de un minuto', function () {
    $fechas = ['created_at' => now(), 'updated_at' => now()];
    $personas = $cuentas = $clientes = $bitacora = [];
    foreach (range(1000, 5999) as $id) {
        $personas[] = ['id' => $id, 'nombres' => "N{$id}", 'apellidos' => "A{$id}", 'documento_tipo' => 'ci', 'documento_numero' => "9{$id}", ...$fechas];
        $cuentas[] = ['id' => $id, 'name' => "Agro {$id} SRL", 'username' => "u{$id}", 'password' => 'x', 'tipo_cuenta' => 'cliente', 'persona_id' => $id, ...$fechas];
        $clientes[] = ['id' => $id, 'usuario_id' => $id, 'tipo' => 'empresa', 'razon_social' => "Agro {$id} SRL", 'documento_fiscal' => "80{$id}", 'empresa' => "Grupo {$id}", ...$fechas];
        foreach (range(1, 4) as $k) {
            $bitacora[] = ['tabla' => 'sol_clientes', 'registro_id' => $id, 'accion' => 'editar', 'despues' => json_encode(['razon_social' => "Agro {$id} SRL"]), 'created_at' => now()];
        }
    }
    foreach (['sec_personas' => $personas, 'sec_usuarios' => $cuentas, 'sol_clientes' => $clientes, 'plt_bitacoras' => $bitacora] as $tabla => $filas) {
        DB::transaction(fn () => collect($filas)->chunk(500)->each(fn ($lote) => DB::table($tabla)->insert($lote->all())));
    }
    $inicio = microtime(true);

    mspMigrar();

    expect(microtime(true) - $inicio)->toBeLessThan(60.0)
        ->and(DB::table('sol_clientes')->where('nombre', 'like', 'Agro %')->count())->toBe(0)
        ->and(DB::table('plt_bitacoras')->where('tabla', 'sol_clientes')->where('despues', 'like', '%SRL%')->count())->toBe(0);
});

it('down() recrea las columnas vacías y devuelve el nombre de la columna', function () {
    mspMigrar();

    mspMigracion('elimina_los_datos_de_empresa_de_los_usuarios')->down();
    mspMigracion('renombra_razon_social_a_nombre')->down();

    expect(Schema::hasColumns('sol_clientes', ['razon_social', 'documento_fiscal', 'empresa', 'tipo']))->toBeTrue()
        ->and(DB::table('sol_clientes')->whereNotNull('documento_fiscal')->count())->toBe(0)
        ->and(DB::table('prv_proveedores')->whereNotNull('empresa')->count())->toBe(0);
});
