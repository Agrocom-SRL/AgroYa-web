<?php

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Database\Seeders\Catalogo\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * `php artisan agroya:crear-admin`: la orquestación de la consola (opciones,
 * los dos prompts ocultos de la contraseña, códigos de salida) contra el
 * esquema completo (SQLite en memoria) y el catálogo real. La regla de
 * negocio en sí (un solo administrador salvo `--otro`, duplicados, catálogo
 * de roles) ya tiene su propia prueba directa sobre el caso de uso en
 * `tests/Unit/Seguridad/CrearAdministradorPlataformaTest.php`; esto cubre
 * la capa fina que falta: que el comando pida lo que tiene que pedir y
 * devuelva el código de salida correcto.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('es');
    $this->seed(CatalogoSeeder::class);
});

it('pide usuario, nombre y la contraseña dos veces, y crea la cuenta', function () {
    $this->artisan('agroya:crear-admin', ['--usuario' => 'admin.plataforma', '--nombre' => 'Admin Plataforma', '--correo' => 'admin@agrocom.example'])
        ->expectsQuestion('Contraseña', 'ClaveSegura123')
        ->expectsQuestion('Confirma la contraseña', 'ClaveSegura123')
        ->assertExitCode(0)
        ->run();

    expect(SecUser::query()->where('username', 'admin.plataforma')->exists())->toBeTrue();
});

it('sin terminal interactiva se niega sin pedir nada', function () {
    $this->artisan('agroya:crear-admin', ['--usuario' => 'x', '--nombre' => 'X', '--no-interaction' => true])
        ->assertExitCode(1)
        ->run();

    expect(SecUser::query()->where('username', 'x')->exists())->toBeFalse();
});

it('si las dos contraseñas no coinciden, no crea la cuenta', function () {
    $this->artisan('agroya:crear-admin', ['--usuario' => 'admin.plataforma', '--nombre' => 'Admin Plataforma'])
        ->expectsQuestion('Contraseña', 'ClaveSegura123')
        ->expectsQuestion('Confirma la contraseña', 'Otra12345')
        ->assertExitCode(1)
        ->run();

    expect(SecUser::query()->where('username', 'admin.plataforma')->exists())->toBeFalse();
});

it('un segundo administrador se niega sin --otro y se permite con --otro', function () {
    $this->artisan('agroya:crear-admin', ['--usuario' => 'primero', '--nombre' => 'Primero'])
        ->expectsQuestion('Contraseña', 'ClaveSegura123')
        ->expectsQuestion('Confirma la contraseña', 'ClaveSegura123')
        ->assertExitCode(0)
        ->run();

    $this->artisan('agroya:crear-admin', ['--usuario' => 'segundo', '--nombre' => 'Segundo', '--no-interaction' => true])
        ->assertExitCode(1)
        ->run();
    expect(SecUser::query()->where('username', 'segundo')->exists())->toBeFalse();

    $this->artisan('agroya:crear-admin', ['--usuario' => 'segundo', '--nombre' => 'Segundo', '--otro' => true])
        ->expectsQuestion('Contraseña', 'OtraClave123')
        ->expectsQuestion('Confirma la contraseña', 'OtraClave123')
        ->assertExitCode(0)
        ->run();

    expect(SecUser::query()->where('username', 'segundo')->exists())->toBeTrue();
});
