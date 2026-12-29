<?php

use App\Dominios\Seguridad\Aplicacion\EliminacionDeContactosDeReferencia;
use App\Dominios\Seguridad\Aplicacion\GestionarContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\ContactoDeReferenciaRechazado;
use App\Dominios\Seguridad\Contratos\LecturaContactosDeReferencia;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/* Contactos de referencia por cuenta (ADR 0109), contra las migraciones reales y los casos de uso reales. */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_usuarios_table']);
    DB::table('sec_contactos_referencia')->delete();
});

/** El código del rechazo, o `null` si la acción pasa. */
function codigoDeContacto(callable $accion): ?string
{
    try {
        $accion();
    } catch (ContactoDeReferenciaRechazado $rechazo) {
        return $rechazo->codigo;
    }

    return null;
}

test('guarda el número en E.164 y no lo repite dentro de la cuenta, aunque otra cuenta lo use', function () {
    $gestion = app(GestionarContactosDeReferencia::class);

    $contacto = $gestion->agregar(1, ['nombre' => ' Rosa ', 'telefono' => '76543210']);
    $gestion->agregar(2, ['nombre' => 'Rosa', 'telefono' => '76543210']);

    expect($contacto->nombre)->toBe('Rosa')
        ->and($contacto->telefono)->toBe('+59176543210')
        ->and(codigoDeContacto(fn () => $gestion->agregar(1, ['nombre' => 'Otra', 'telefono' => '+591 76543210'])))->toBe('contacto_repetido');
});

test('el sexto se rechaza y eliminar libera el lugar y el número', function () {
    $gestion = app(GestionarContactosDeReferencia::class);
    foreach (range(1, 5) as $n) {
        $ultimo = $gestion->agregar(1, ['nombre' => "C{$n}", 'telefono' => "7000000{$n}"]);
    }

    expect(codigoDeContacto(fn () => $gestion->agregar(1, ['nombre' => 'C6', 'telefono' => '70000006'])))->toBe('limite_de_contactos');

    $gestion->eliminar(1, $ultimo->id);

    expect($gestion->agregar(1, ['nombre' => 'C6', 'telefono' => '70000005'])->nombre)->toBe('C6');
});

test('un contacto de otra cuenta responde como si no existiera', function () {
    $gestion = app(GestionarContactosDeReferencia::class);
    $ajeno = $gestion->agregar(2, ['nombre' => 'Beto', 'telefono' => '70000001']);

    expect(codigoDeContacto(fn () => $gestion->actualizar(1, $ajeno->id, ['nombre' => 'X', 'telefono' => '70000002'])))->toBe('contacto_no_existe')
        ->and(codigoDeContacto(fn () => $gestion->eliminar(1, $ajeno->id)))->toBe('contacto_no_existe')
        ->and($gestion->listar(1))->toHaveCount(0);
});

test('al anonimizar la cuenta se borran físicamente solo los suyos', function () {
    $gestion = app(GestionarContactosDeReferencia::class);
    $gestion->agregar(1, ['nombre' => 'Rosa', 'telefono' => '70000001']);
    $gestion->agregar(2, ['nombre' => 'Beto', 'telefono' => '70000002']);

    app(EliminacionDeContactosDeReferencia::class)->anonimizar(1);

    expect(DB::table('sec_contactos_referencia')->pluck('usuario_id')->all())->toBe([2])
        ->and(app(LecturaContactosDeReferencia::class)->deCuentas([1, 2]))->toHaveKeys([2])->not->toHaveKey(1);
});

test('la bitácora de un contacto creado, editado y borrado queda sin nombre ni número al eliminar la cuenta', function () {
    DB::table('plt_bitacoras')->delete();
    $gestion = app(GestionarContactosDeReferencia::class);

    $contacto = $gestion->agregar(1, ['nombre' => 'Rosa Condori', 'telefono' => '70000001']);
    $gestion->actualizar(1, $contacto->id, ['nombre' => 'Rosa Vargas', 'telefono' => '70000002']);
    $gestion->eliminar(1, $contacto->id);

    app(EliminacionDeContactosDeReferencia::class)->anonimizar(1);

    $filas = DB::table('plt_bitacoras')->where('tabla', 'sec_contactos_referencia')->get();
    $valores = $filas->map(fn ($fila): string => $fila->antes.$fila->despues)->implode('');

    expect($filas->pluck('accion')->all())->toContain('creado', 'actualizado', 'eliminado')
        ->and($valores)->not->toContain('Rosa')->not->toContain('7000000');
});
