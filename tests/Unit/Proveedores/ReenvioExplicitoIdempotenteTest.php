<?php

use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Proveedores\Aplicacion\ReenviarARevision;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `POST /api/proveedores/mi/reenviar` y `POST /api/proveedores/operadores/{id}/reenviar` (ambos resueltos por
 * `ReenviarARevision`) tienen que seguir respondiendo éxito cuando la app vieja llama al endpoint explícito
 * justo después de subir el último documento obligatorio: desde el ADR 0100 punto D.14, esa subida ya reenvió
 * sola al sujeto rechazado (`ReenviarSiEstaCompleto`), así que el sujeto puede llegar a este caso de uso ya
 * `pendiente`. Antes de este fix, `ResolverAprobacion` respondía `TransicionDeAprobacionInvalida` (la tabla de
 * transiciones no admite `pendiente → pendiente`); ahora el caso de uso detecta que ya no hay nada que
 * transicionar y responde éxito sin repetir la transición ni la bitácora (invariante 3 de CLAUDE.md por
 * analogía). Los demás rechazos (estado que no admite reenviar) se mantienen.
 */

uses(TestCase::class);

const REI_USUARIO_TITULAR = 711;
const REI_USUARIO_OPERADOR = 712;
const REI_PROVEEDOR_ID = 71;
const REI_OPERADOR_ID = 72;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();

    foreach ([REI_USUARIO_TITULAR, REI_USUARIO_OPERADOR] as $id) {
        DB::table('sec_usuarios')->insert(['id' => $id, 'name' => "U{$id}", 'username' => "u{$id}", 'password' => 'x', 'type' => 'interno', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
});

function reiProveedor(string $estado): void
{
    DB::table('prv_proveedores')->insert([
        'id' => REI_PROVEEDOR_ID, 'usuario_titular_id' => REI_USUARIO_TITULAR, 'tipo' => 'independiente', 'razon_social' => 'Proveedor de prueba',
        'documento_fiscal' => '1234567', 'telefono' => null, 'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function reiOperador(string $estado): void
{
    DB::table('prv_proveedores')->insert([
        'id' => REI_PROVEEDOR_ID, 'usuario_titular_id' => REI_USUARIO_TITULAR, 'tipo' => 'tercero', 'razon_social' => 'Fumigaciones de prueba',
        'documento_fiscal' => '999', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('prv_operadores')->insert([
        'id' => REI_OPERADOR_ID, 'proveedor_id' => REI_PROVEEDOR_ID, 'usuario_id' => REI_USUARIO_OPERADOR, 'estado' => $estado,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function reiHistorial(string $sujetoTipo, int $sujetoId): Collection
{
    return DB::table('prv_cambios_estado')->where('sujeto_tipo', $sujetoTipo)->where('sujeto_id', $sujetoId)->get();
}

test('reenviar un proveedor ya pendiente (porque se reenvió solo) responde éxito sin repetir la transición ni la bitácora', function () {
    reiProveedor('pendiente');

    app(ReenviarARevision::class)->ejecutar(REI_USUARIO_TITULAR, TipoSujeto::Proveedor, REI_PROVEEDOR_ID);

    expect(DB::table('prv_proveedores')->where('id', REI_PROVEEDOR_ID)->value('estado'))->toBe('pendiente')
        ->and(reiHistorial('proveedor', REI_PROVEEDOR_ID))->toHaveCount(0);
});

test('reenviar un operador ya pendiente (porque se reenvió solo) responde éxito sin repetir la transición ni la bitácora', function () {
    reiOperador('pendiente');

    app(ReenviarARevision::class)->ejecutar(REI_USUARIO_OPERADOR, TipoSujeto::Operador, REI_OPERADOR_ID);

    expect(DB::table('prv_operadores')->where('id', REI_OPERADOR_ID)->value('estado'))->toBe('pendiente')
        ->and(reiHistorial('operador', REI_OPERADOR_ID))->toHaveCount(0);
});

test('reenviar un proveedor rechazado sigue aplicando la transición normal, con su bitácora', function () {
    reiProveedor('rechazado');

    app(ReenviarARevision::class)->ejecutar(REI_USUARIO_TITULAR, TipoSujeto::Proveedor, REI_PROVEEDOR_ID);

    expect(DB::table('prv_proveedores')->where('id', REI_PROVEEDOR_ID)->value('estado'))->toBe('pendiente');

    $historial = reiHistorial('proveedor', REI_PROVEEDOR_ID);
    expect($historial)->toHaveCount(1)
        ->and($historial->first()->accion)->toBe('reenviar')
        ->and($historial->first()->origen)->toBe('solicitante');
});

test('reenviar un operador rechazado sigue aplicando la transición normal, con su bitácora', function () {
    reiOperador('rechazado');

    app(ReenviarARevision::class)->ejecutar(REI_USUARIO_OPERADOR, TipoSujeto::Operador, REI_OPERADOR_ID);

    expect(DB::table('prv_operadores')->where('id', REI_OPERADOR_ID)->value('estado'))->toBe('pendiente');

    $historial = reiHistorial('operador', REI_OPERADOR_ID);
    expect($historial)->toHaveCount(1)
        ->and($historial->first()->accion)->toBe('reenviar');
});

test('reenviar un proveedor aprobado sigue rechazándose: ese estado no admite reenviar', function () {
    reiProveedor('aprobado');

    expect(fn () => app(ReenviarARevision::class)->ejecutar(REI_USUARIO_TITULAR, TipoSujeto::Proveedor, REI_PROVEEDOR_ID))
        ->toThrow(TransicionDeAprobacionInvalida::class);

    expect(DB::table('prv_proveedores')->where('id', REI_PROVEEDOR_ID)->value('estado'))->toBe('aprobado')
        ->and(reiHistorial('proveedor', REI_PROVEEDOR_ID))->toHaveCount(0);
});

test('reenviar un proveedor ajeno sigue rechazándose, sin importar su estado', function () {
    reiProveedor('pendiente');

    expect(fn () => app(ReenviarARevision::class)->ejecutar(REI_USUARIO_OPERADOR, TipoSujeto::Proveedor, REI_PROVEEDOR_ID))
        ->toThrow(RegistroInvalido::class);
});
