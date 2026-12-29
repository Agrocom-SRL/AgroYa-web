<?php

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes y operadores son solo personas (ADR 0115): se borran el documento fiscal, la empresa y el tipo de cliente, y se
 * redactan sus valores anteriores en la bitácora. Los datos de la titular (`sec_datos_empresa`) y la fila `propio` no se
 * tocan en la bitácora. Borrado decidido por el dueño, con respaldo previo al desplegar. Reentrante: cada paso comprueba
 * si ya está hecho. `down()` recrea las columnas VACÍAS (los datos no vuelven; salen del respaldo).
 */
return new class extends Migration
{
    public function up(): void
    {
        $redactar = app(RedactarBitacora::class);
        $claves = ['razon_social', 'documento_fiscal', 'empresa'];

        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (! Schema::hasTable($tabla) || ! Schema::hasTable('plt_bitacoras')) {
                continue;
            }

            $ids = DB::table($tabla)->when($tabla === 'prv_proveedores', fn ($q) => $q->where('tipo', '!=', 'propio'))->pluck('id')->map(fn ($id): int => (int) $id)->all();

            foreach (array_chunk($ids, 500) as $lote) {
                $redactar->registros($tabla, $lote, $claves);
            }
        }

        if (DB::getDriverName() === 'mariadb' && Schema::hasTable('sol_clientes')) {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}sol_clientes` DROP CONSTRAINT IF EXISTS `{$p}sol_clientes_tipo_check`");
        }

        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }

            if (Schema::hasIndex($tabla, "{$tabla}_documento_fiscal_activo_unique")) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropUnique("{$tabla}_documento_fiscal_activo_unique"));
            }

            // La columna generada primero: depende de `documento_fiscal`.
            $columnas = $tabla === 'sol_clientes' ? ['documento_fiscal_activo', 'documento_fiscal', 'empresa', 'tipo'] : ['documento_fiscal_activo', 'documento_fiscal', 'empresa'];

            foreach ($columnas as $columna) {
                if ($this->existe($tabla, $columna)) {
                    Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($columna));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if ($this->existe($tabla, 'documento_fiscal')) {
                continue;
            }

            Schema::table($tabla, function (Blueprint $t) use ($tabla): void {
                $t->string('documento_fiscal', 30)->nullable();
                $t->string('empresa', 150)->nullable();

                if ($tabla === 'sol_clientes') {
                    $t->string('tipo', 10)->default('persona');
                }

                $t->string('documento_fiscal_activo', 30)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `documento_fiscal` END')->invisible();
                $t->unique(['documento_fiscal_activo'], "{$tabla}_documento_fiscal_activo_unique");
            });
        }

        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}sol_clientes` ADD CONSTRAINT `{$p}sol_clientes_tipo_check` CHECK (`tipo` IN ('persona', 'empresa'))");
        }
    }

    /** Las columnas invisibles no salen en `hasColumn` de todos los motores: se prueba con una consulta. */
    private function existe(string $tabla, string $columna): bool
    {
        if (Schema::hasColumn($tabla, $columna)) {
            return true;
        }

        try {
            DB::table($tabla)->select($columna)->limit(1)->get();

            return true;
        } catch (QueryException) {
            return false;
        }
    }
};
