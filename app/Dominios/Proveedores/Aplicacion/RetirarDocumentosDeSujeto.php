<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Proveedores\Contratos\RetiroDeDocumentos;
use Illuminate\Support\Facades\DB;

/** Borra los documentos (archivo y fila) de unos sujetos. Idempotente: sin documentos no hace nada. */
final class RetirarDocumentosDeSujeto implements RetiroDeDocumentos
{
    public function __construct(private readonly AlmacenDeMedios $almacen) {}

    public function retirar(string $sujetoTipo, array $sujetoIds): void
    {
        $disco = (string) config('proveedores.disco_documentos', 'local');

        // `DB::table` no aplica el borrado lógico: una fila ya marcada también se retira, con su archivo.
        foreach (DB::table('prv_documentos')->where('sujeto_tipo', $sujetoTipo)->whereIn('sujeto_id', $sujetoIds)->get(['id', 'archivo_ref']) as $documento) {
            $this->almacen->borrar($documento->archivo_ref, $disco);
            DB::table('prv_documentos')->where('id', $documento->id)->delete();
        }
    }
}
