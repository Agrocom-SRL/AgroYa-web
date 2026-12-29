<?php

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El nombre de la ficha pasa a ser el de la persona de la cuenta (ADR 0115) y, si no tiene persona, el de la cuenta. Sin
 * ninguna de las dos no se inventa: se deja y lo listan `clientes:revisar-nombres` y `proveedores:revisar-terceros`. Si
 * la cuenta se llamaba igual que la razón social y tiene persona, la cuenta también toma el nombre de la persona y se
 * redacta `name` en la bitácora de esa cuenta. El
 * proveedor `propio` (la titular) y las fichas anonimizadas no cambian. Repetible: el resultado sale de la persona y de
 * la cuenta, no del valor anterior de la ficha. Sin `down()`: los valores anteriores salen del respaldo.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rellenar('sol_clientes', 'usuario_id');
        $this->rellenar('prv_proveedores', 'usuario_titular_id');
    }

    public function down(): void {}

    private function rellenar(string $tabla, string $columnaDeCuenta): void
    {
        if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, 'nombre') || ! Schema::hasTable('sec_usuarios') || ! Schema::hasTable('sec_personas') || ! Schema::hasTable('prv_operadores')) {
            return;
        }

        DB::table($tabla)
            ->when($tabla === 'prv_proveedores', fn ($q) => $q->where('tipo', '!=', 'propio'))
            ->whereNotIn('nombre', [__('seguridad.eliminacion.nombre_anonimo'), '[eliminado]'])
            ->select(['id', 'nombre', $columnaDeCuenta])
            ->chunkById(500, function ($filas) use ($tabla, $columnaDeCuenta): void {
                $cuentaDe = [];
                foreach ($filas as $fila) {
                    $cuentaDe[$fila->id] = $fila->{$columnaDeCuenta};
                }

                // Proveedor sin titular (cargado a mano): la persona de su primer operador.
                $sinCuenta = array_keys(array_filter($cuentaDe, static fn ($id): bool => $id === null));
                if ($tabla === 'prv_proveedores' && $sinCuenta !== []) {
                    foreach (DB::table('prv_operadores')->whereIn('proveedor_id', $sinCuenta)->whereNull('deleted_at')->orderByDesc('id')->get(['proveedor_id', 'usuario_id']) as $operador) {
                        $cuentaDe[$operador->proveedor_id] = $operador->usuario_id;
                    }
                }

                $cuentas = DB::table('sec_usuarios')->whereIn('id', array_filter($cuentaDe))->get(['id', 'name', 'persona_id', 'tipo_cuenta'])->keyBy('id');
                $personas = DB::table('sec_personas')->whereIn('id', $cuentas->pluck('persona_id')->filter()->all())->get(['id', 'nombres', 'apellidos'])->keyBy('id');

                // Ficha y cuenta juntas: un corte no puede separar el nombre de su origen.
                DB::transaction(function () use ($tabla, $filas, $cuentaDe, $cuentas, $personas): void {
                    $renombradas = [];

                    foreach ($filas as $fila) {
                        $cuenta = $cuentas->get($cuentaDe[$fila->id] ?? 0);

                        if ($cuenta === null) {
                            continue;
                        }

                        $persona = $personas->get($cuenta->persona_id ?? 0);
                        $dePersona = $persona === null ? '' : mb_substr(trim($persona->nombres.' '.$persona->apellidos), 0, 150);

                        if ($dePersona !== '' && $cuenta->name === $fila->nombre && $cuenta->name !== $dePersona && $cuenta->tipo_cuenta !== 'panel') {
                            DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['name' => $dePersona]);
                            $renombradas[] = (int) $cuenta->id;
                        }

                        $nombre = $dePersona !== '' ? $dePersona : mb_substr(trim((string) $cuenta->name), 0, 150);

                        if ($nombre !== '' && $nombre !== $fila->nombre) {
                            DB::table($tabla)->where('id', $fila->id)->update(['nombre' => $nombre]);
                        }
                    }

                    // Solo las cuentas que se llamaban como la razón social: su historial de `name` también la guarda.
                    if ($renombradas !== [] && Schema::hasTable('plt_bitacoras')) {
                        app(RedactarBitacora::class)->registros('sec_usuarios', $renombradas, ['name']);
                    }
                });
            });
    }
};
