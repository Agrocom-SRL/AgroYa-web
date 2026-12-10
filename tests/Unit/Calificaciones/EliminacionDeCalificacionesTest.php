<?php

use App\Dominios\Calificaciones\Aplicacion\EliminacionDeCalificaciones;
use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Las calificaciones de una cuenta eliminada (ADR 0047, punto 6): de las que dio y de las que recibió (como cliente, como
 * proveedor del que es titular o como operador) se conservan el puntaje y las etiquetas, y se borra el comentario libre,
 * también de la bitácora. Las de otras cuentas no se tocan.
 */

uses(TestCase::class);

const EDC_CLIENTE = 31;

const EDC_PROVEEDOR = 32;

const EDC_OPERADOR = 33;

const EDC_OTRO = 34;

function edcMundo(): void
{
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sol_clientes_table', 'create_prv_proveedores_table', 'create_prv_operadores_table', 'create_cal_calificaciones_table']);

    foreach (['plt_bitacoras', 'cal_calificaciones', 'prv_operadores', 'prv_proveedores', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => EDC_CLIENTE, 'tipo' => 'persona', 'razon_social' => 'Luis Antelo', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_proveedores')->insert(['id' => 2, 'usuario_titular_id' => EDC_PROVEEDOR, 'tipo' => 'independiente', 'razon_social' => 'Drones del Este', 'documento_fiscal' => '1', 'telefono' => '1', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert(['id' => 3, 'proveedor_id' => 2, 'usuario_id' => EDC_OPERADOR, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
}

function edcCalificacion(int $id, int $autor, string $autorRol, string $sujetoTipo, int $sujetoId): void
{
    DB::table('cal_calificaciones')->insert([
        'id' => $id, 'uuid_cliente' => sprintf('20000000-0000-4000-8000-%012d', $id), 'solicitud_id' => $id, 'proveedor_id' => 2, 'cliente_id' => 1,
        'autor_usuario_id' => $autor, 'autor_rol' => $autorRol, 'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'estrellas' => 4,
        'etiquetas' => json_encode(['puntual']), 'comentario' => 'Luis pagó tarde, su número es 70012345', 'estado' => 'visible', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('plt_bitacoras')->insert(['usuario_id' => $autor, 'tabla' => 'cal_calificaciones', 'registro_id' => $id, 'accion' => 'creado', 'antes' => null, 'despues' => json_encode(['estrellas' => 4, 'comentario' => 'Luis pagó tarde, su número es 70012345']), 'created_at' => now()]);
}

it('borra el comentario de las calificaciones que dio y recibió el cliente y conserva puntaje y etiquetas', function () {
    edcMundo();
    edcCalificacion(1, EDC_CLIENTE, 'cliente', 'proveedor', 2);
    edcCalificacion(2, EDC_PROVEEDOR, 'proveedor', 'cliente', 1);
    edcCalificacion(3, EDC_OTRO, 'cliente', 'proveedor', 2);

    app(EliminacionDeCalificaciones::class)->anonimizar(EDC_CLIENTE);

    $filas = DB::table('cal_calificaciones')->orderBy('id')->get();
    expect($filas->pluck('comentario')->all())->toBe([null, null, 'Luis pagó tarde, su número es 70012345'])
        ->and($filas->pluck('estrellas')->map(fn ($e) => (int) $e)->all())->toBe([4, 4, 4])
        ->and(json_decode($filas[0]->etiquetas, true))->toBe(['puntual'])
        ->and(json_decode(DB::table('plt_bitacoras')->where('registro_id', 2)->value('despues'), true))->toBe(['estrellas' => 4, 'comentario' => RedactarBitacora::REDACTADO])
        ->and(json_decode(DB::table('plt_bitacoras')->where('registro_id', 3)->value('despues'), true)['comentario'])->not->toBe(RedactarBitacora::REDACTADO);
});

it('el titular de un proveedor y un operador pierden el comentario de lo que recibieron', function () {
    edcMundo();
    edcCalificacion(1, EDC_CLIENTE, 'cliente', 'proveedor', 2);
    edcCalificacion(2, EDC_CLIENTE, 'cliente', 'operador', 3);

    app(EliminacionDeCalificaciones::class)->anonimizar(EDC_OPERADOR);
    expect(DB::table('cal_calificaciones')->orderBy('id')->pluck('comentario')->all())->toBe(['Luis pagó tarde, su número es 70012345', null]);

    app(EliminacionDeCalificaciones::class)->anonimizar(EDC_PROVEEDOR);
    expect(DB::table('cal_calificaciones')->orderBy('id')->pluck('comentario')->all())->toBe([null, null])
        ->and(app(EliminacionDeCalificaciones::class)->impedimentos(EDC_PROVEEDOR))->toBe([]);
});
