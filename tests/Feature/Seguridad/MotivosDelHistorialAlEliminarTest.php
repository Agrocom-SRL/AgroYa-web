<?php

use App\Dominios\Proveedores\Aplicacion\EliminacionDeProveedor;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeCliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/* El motivo de una suspensión es texto libre de la oficina: al eliminar la cuenta no queda en la ficha ni en su historial. */

uses(RefreshDatabase::class);

test('eliminar la cuenta borra el motivo de suspensión de la ficha, del historial y de la bitácora', function (string $tipo) {
    $usuario = SecUser::factory()->create()->id;
    $motivo = 'Juan Pérez insultó a la otra parte';
    $fechas = ['created_at' => now(), 'updated_at' => now()];
    $paso = ['estado_anterior' => 'aprobado', 'estado_nuevo' => 'suspendido', 'accion' => 'suspender', 'origen' => 'panel', 'motivo' => $motivo, ...$fechas];

    if ($tipo === 'cliente') {
        [$ficha, $historial, $participante] = ['sol_clientes', 'sol_cliente_cambios_estado', EliminacionDeCliente::class];
        $id = DB::table($ficha)->insertGetId(['usuario_id' => $usuario, 'nombre' => 'Juan Pérez', 'estado' => 'suspendido', 'motivo_estado' => $motivo, ...$fechas]);
        $fila = DB::table($historial)->insertGetId(['cliente_id' => $id, ...$paso]);
    } else {
        [$ficha, $historial, $participante] = ['prv_operadores', 'prv_cambios_estado', EliminacionDeProveedor::class];
        $proveedor = DB::table('prv_proveedores')->insertGetId(['usuario_titular_id' => $usuario, 'tipo' => 'independiente', 'nombre' => 'Juan Pérez', 'estado' => 'suspendido', ...$fechas]);
        $id = DB::table($ficha)->insertGetId(['proveedor_id' => $proveedor, 'usuario_id' => $usuario, 'estado' => 'suspendido', 'motivo_estado' => $motivo, ...$fechas]);
        $fila = DB::table($historial)->insertGetId(['sujeto_tipo' => 'operador', 'sujeto_id' => $id, ...$paso]);
    }
    DB::table('plt_bitacoras')->delete();
    $bitacora = DB::table('plt_bitacoras')->insertGetId(['tabla' => $historial, 'registro_id' => $fila, 'accion' => 'creado', 'despues' => json_encode(['motivo' => $motivo]), 'created_at' => now()]);

    app($participante)->anonimizar($usuario);

    expect(DB::table($ficha)->where('id', $id)->value('motivo_estado'))->toBeNull()
        ->and(DB::table($historial)->where('id', $fila)->value('motivo'))->toBe(__('seguridad.eliminacion.motivo_borrado'))
        ->and((string) DB::table('plt_bitacoras')->where('id', $bitacora)->value('despues'))->not->toContain('insultó');
})->with(['cliente', 'operador']);
