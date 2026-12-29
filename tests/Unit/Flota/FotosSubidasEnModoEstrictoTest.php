<?php

use App\Dominios\Flota\Contratos\LecturaDrones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `ONLY_FULL_GROUP_BY` (modo estricto, en MySQL y MariaDB) rechaza `select *` en una consulta agrupada. SQLite la acepta,
 * así que además del resultado se comprueba el SQL que sale.
 */

uses(TestCase::class);

it('las fotos subidas se cuentan por dron con una consulta válida en modo estricto', function () {
    Esquema::migrar(['create_prv_proveedores_table', 'create_flo_drones_table', 'create_flo_dron_fotos_table']);
    Schema::disableForeignKeyConstraints();
    DB::table('flo_dron_fotos')->delete();
    DB::table('flo_drones')->delete();
    DB::table('flo_drones')->insert(['id' => 1, 'dueno_proveedor_id' => 7, 'operador_proveedor_id' => 7, 'marca' => 'DJI', 'modelo' => 'T40', 'capacidad_tanque_l' => '40', 'estado' => 'aprobado', 'origen' => 'flota_agrocom', 'created_at' => now(), 'updated_at' => now()]);
    foreach (range(1, 6) as $numero) {
        DB::table('flo_dron_fotos')->insert(['dron_id' => 1, 'archivo' => "{$numero}.jpg", 'estado' => 'en_revision', 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::enableQueryLog();

    expect(app(LecturaDrones::class)->tieneDronConFotosSubidas(7))->toBeTrue()
        ->and(app(LecturaDrones::class)->tieneDronConFotosSubidas(8))->toBeFalse();

    $agrupadas = array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $sql): bool => str_contains($sql, 'group by'));
    expect($agrupadas)->not->toBeEmpty();
    foreach ($agrupadas as $sql) {
        expect($sql)->not->toContain('select * from "flo_dron_fotos"');
    }
});
