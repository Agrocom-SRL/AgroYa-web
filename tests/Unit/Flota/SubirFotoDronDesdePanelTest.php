<?php

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\GeneradorDeDerivados;
use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use App\Dominios\Flota\Aplicacion\GestionarFotosDeDron;
use App\Dominios\Flota\Aplicacion\MaquinaEstados\MaquinaEstadosFotoDeDron;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

test('subirDesdePanel agrega una foto sin verificar propiedad del dron', function () {
    $admin_id = DB::table('sec_usuarios')->insertGetId([
        'nombre' => 'Admin Test',
        'email' => 'admin-test@example.com',
        'email_verified_at' => now(),
        'password' => bcrypt('password'),
        'tipo_cuenta' => 'panel',
        'estado' => 'activo',
    ]);

    $proveedor_id = DB::table('pro_proveedores')->insertGetId([
        'usuario_id' => null,
        'razon_social' => 'Proveedor Test',
        'documento_tipo' => 'cedula',
        'documento_numero' => '123456789',
        'estado' => 'aprobado',
    ]);

    $dron_id = DB::table('flo_drones')->insertGetId([
        'dueno_proveedor_id' => $proveedor_id,
        'marca' => 'DJI',
        'modelo' => 'Phantom',
        'estado' => 'pendiente',
        'origen' => 'externo',
    ]);

    $archivo = UploadedFile::fake()->image('foto.jpg', 100, 100);

    $gestion = app(GestionarFotosDeDron::class);
    $foto = $gestion->subirDesdePanel($dron_id, $archivo, $admin_id);

    expect($foto)->toHaveKeys(['id', 'dron_id', 'estado', 'url'])
        ->and($foto['dron_id'])->toBe($dron_id)
        ->and($foto['estado'])->toBe('en_revision');

    // Verificar que quedó registrado con el admin_id
    $registrada = DB::table('flo_dron_fotos')->find($foto['id']);
    expect($registrada->created_by)->toBe($admin_id);
});

test('subirDesdePanel lanza excepción si dron no existe', function () {
    $admin_id = 1;
    $archivo = UploadedFile::fake()->image('foto.jpg');

    $gestion = app(GestionarFotosDeDron::class);

    expect(fn () => $gestion->subirDesdePanel(999999, $archivo, $admin_id))
        ->toThrow(OperacionDeFlotaInvalida::class);
});
