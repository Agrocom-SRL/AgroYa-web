<?php

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Borra de la bitácora los datos de empresa de los usuarios (ADR 0115). Se decide por el ORIGEN: solo las filas de la
 * ficha del usuario (tabla + id) y solo esas claves; nunca se busca un texto. Los datos de la titular y la fila `propio`
 * no se tocan. `tipo` solo se redacta en el cliente (en el proveedor es su clase, no un dato de empresa). Repetible: lo
 * ya redactado no cambia. `down()` no devuelve nada (salen del respaldo).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plt_bitacoras')) {
            return;
        }

        $redactar = app(RedactarBitacora::class);
        $claves = ['sol_clientes' => ['razon_social', 'documento_fiscal', 'empresa', 'tipo'], 'prv_proveedores' => ['razon_social', 'documento_fiscal', 'empresa']];

        foreach ($claves as $tabla => $deLaTabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }

            DB::table($tabla)
                ->when($tabla === 'prv_proveedores', fn ($q) => $q->where('tipo', '!=', 'propio'))
                ->select('id')
                ->chunkById(500, function ($filas) use ($redactar, $tabla, $deLaTabla): void {
                    // Un lote por transacción: miles de actualizaciones sueltas tardan demasiado.
                    DB::transaction(fn () => $redactar->registros($tabla, $filas->map(fn (object $f): int => (int) $f->id)->all(), $deLaTabla));
                });
        }
    }

    public function down(): void {}
};
