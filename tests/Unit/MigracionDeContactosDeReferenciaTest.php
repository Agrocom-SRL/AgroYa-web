<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/* La migración que traslada los contactos del cliente a la cuenta (ADR 0109), sobre la tabla vieja real. */

uses(TestCase::class);

test('traslada sin dejar vigentes repetidos ni vacíos, redacta la bitácora vieja y se puede repetir si se cortó', function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sol_clientes_table', 'create_sol_solicitudes_servicio_table', 'create_sol_cliente_contactos_table']);

    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => 501, 'tipo' => 'persona', 'razon_social' => 'Ana', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[1, 'Uno', 'anexo 12A'], [2, 'Dos', 'ANEXO 12a'], [3, 'Vacío', '   '], [4, 'Cuatro', '70000004']] as [$id, $nombre, $telefono]) {
        DB::table('sol_cliente_contactos')->insert(['id' => $id, 'cliente_id' => 1, 'nombre' => $nombre, 'telefono' => $telefono, 'es_principal' => false, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('plt_bitacoras')->insert(['tabla' => 'sol_cliente_contactos', 'registro_id' => 99, 'accion' => 'creado', 'despues' => json_encode(['nombre' => 'Tercero', 'telefono' => '70000099', 'cargo' => 'Capataz'])]);

    // Un intento anterior cortado a medias: la tabla nueva ya existe y la vieja sigue.
    Schema::create('sec_contactos_referencia', fn ($table) => $table->id());

    (require database_path('migrations/2027_02_19_110000_crea_sec_contactos_referencia.php'))->up();

    $filas = DB::table('sec_contactos_referencia')->orderBy('nombre')->get();

    expect($filas)->toHaveCount(4)
        ->and($filas->whereNull('deleted_at')->pluck('nombre')->values()->all())->toBe(['Cuatro', 'Uno'])
        ->and(json_decode((string) DB::table('plt_bitacoras')->value('despues'), true))->toBe(['nombre' => '[eliminado]', 'telefono' => '[eliminado]', 'cargo' => '[eliminado]'])
        ->and(Schema::hasTable('sol_cliente_contactos'))->toBeFalse()
        ->and(Schema::hasColumn('sol_solicitudes_servicio', 'contacto_id'))->toBeFalse();
});
