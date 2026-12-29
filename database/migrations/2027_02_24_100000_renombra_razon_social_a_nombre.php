<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes y operadores son solo personas (ADR 0115): `razon_social` pasa a `nombre` y se rellena con el nombre de la
 * persona de la cuenta y, si falta, con el de la cuenta. El proveedor `propio` conserva el suyo (es la titular), igual que
 * las fichas anonimizadas. Reentrante. Sin `up` en la bitácora: es una copia derivada, no una decisión de alguien.
 * `down()` devuelve el nombre de la columna; los valores anteriores no vuelven.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'razon_social')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('razon_social', 'nombre'));
            }
        }

        $this->rellenar('sol_clientes', 'usuario_id');
        $this->rellenar('prv_proveedores', 'usuario_titular_id');
    }

    public function down(): void
    {
        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (Schema::hasColumn($tabla, 'nombre')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('nombre', 'razon_social'));
            }
        }
    }

    private function rellenar(string $tabla, string $columnaDeCuenta): void
    {
        if (! Schema::hasTable($tabla) || ! Schema::hasTable('sec_usuarios') || ! Schema::hasTable('sec_personas') || ! Schema::hasTable('prv_operadores')) {
            return;
        }

        DB::table($tabla)
            ->when($tabla === 'prv_proveedores', fn ($q) => $q->where('tipo', '!=', 'propio'))
            ->where('nombre', '!=', __('seguridad.eliminacion.nombre_anonimo'))
            ->orderBy('id')
            ->chunkById(200, function ($filas) use ($tabla, $columnaDeCuenta): void {
                foreach ($filas as $fila) {
                    $cuentaId = $fila->{$columnaDeCuenta};

                    // Proveedor sin titular (una empresa cargada a mano): la persona de su primer operador.
                    if ($cuentaId === null && $tabla === 'prv_proveedores') {
                        $cuentaId = DB::table('prv_operadores')->where('proveedor_id', $fila->id)->whereNull('deleted_at')->orderBy('id')->value('usuario_id');
                    }

                    if ($cuentaId === null) {
                        continue;
                    }

                    $cuenta = DB::table('sec_usuarios')->where('id', $cuentaId)->first(['name', 'persona_id']);
                    $persona = $cuenta?->persona_id === null ? null : DB::table('sec_personas')->where('id', $cuenta->persona_id)->first(['nombres', 'apellidos']);
                    $nombre = $persona === null ? '' : trim($persona->nombres.' '.$persona->apellidos);
                    $nombre = $nombre !== '' ? $nombre : trim((string) $cuenta?->name);

                    if ($nombre !== '') {
                        DB::table($tabla)->where('id', $fila->id)->update(['nombre' => mb_substr($nombre, 0, 150)]);
                    }
                }
            });
    }
};
