<?php

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use Database\Seeders\Catalogo\DatosOrganizacionSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;

/*
 * El seeder de catálogo carga los datos reales de la organización en una
 * instalación limpia y, si el administrador ya los editó, solo completa lo
 * vacío.
 */

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_datos_empresa_table', 'create_sec_datos_fiscales_table', 'create_sec_datos_sitio_table',
        'unifica_datos_fiscales_en_datos_empresa',
    ]);
    foreach (['sec_datos_sitio', 'sec_datos_empresa'] as $tabla) {
        DB::table($tabla)->delete();
    }
    cache()->flush();
});

it('en una base limpia carga la empresa y el sitio público', function () {
    $this->seed(DatosOrganizacionSeeder::class);

    $empresa = SecDatosEmpresa::query()->sole();
    expect($empresa->only(array_keys(DatosOrganizacionSeeder::EMPRESA)))->toBe(DatosOrganizacionSeeder::EMPRESA)
        ->and(SecDatosSitio::query()->sole()->only(array_keys(DatosOrganizacionSeeder::SITIO)))->toBe(DatosOrganizacionSeeder::SITIO);

    $this->withoutVite()->get('/soporte')->assertOk()->assertSee('+591 77316593')->assertSee('developeragrocom@gmail.com');
});

it('es idempotente y no pisa lo que el administrador ya editó', function () {
    SecDatosEmpresa::query()->create(['nombre' => 'Mi empresa', 'rubro' => 'Drones', 'email' => 'oficina@agrocom.com.bo', 'telefono' => '']);

    $this->seed(DatosOrganizacionSeeder::class);
    $this->seed(DatosOrganizacionSeeder::class);

    $empresa = SecDatosEmpresa::query()->sole();
    expect($empresa->nombre)->toBe('Mi empresa')
        ->and($empresa->email)->toBe('oficina@agrocom.com.bo')
        ->and($empresa->telefono)->toBe('+591 77316593')
        ->and($empresa->direccion)->toBe(DatosOrganizacionSeeder::EMPRESA['direccion'])
        ->and(SecDatosSitio::query()->count())->toBe(1);
});
