<?php

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Las eliminaciones ya ejecutadas dejaron `prv_proveedores.documento_identidad` con su valor (ADR 0047, punto 6): se borra, y
 * también su copia en la bitácora. Es un dato personal que no debía quedar, así que no pasa a `respaldo_*` y `down()` no lo
 * devuelve.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('prv_proveedores')
            ->whereIn('usuario_titular_id', DB::table('sec_eliminaciones')->where('estado', 'ejecutada')->select('usuario_id'))
            ->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        DB::table('prv_proveedores')->whereIn('id', $ids)->update(['documento_identidad' => null]);
        app(RedactarBitacora::class)->registros('prv_proveedores', $ids, ['documento_identidad']);
    }

    public function down(): void {}
};
