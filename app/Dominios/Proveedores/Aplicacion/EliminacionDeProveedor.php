<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Proveedores aporta a la eliminación de una cuenta de proveedor o operador (ADR 0047, puntos 3 y 6): los operadores
 * vinculados activos de la empresa de la que la cuenta es titular la impiden (hay que liberarlos); al ejecutarla se borran los
 * documentos (con sus archivos) y los datos personales de la ficha: razón social, documento fiscal, teléfono y licencia. La
 * ficha y su historial de estados se conservan porque los servicios y las calificaciones la referencian.
 */
final class EliminacionDeProveedor implements ParticipanteDeEliminacion
{
    public function __construct(private readonly AlmacenDeMedios $almacen, private readonly RedactarBitacora $bitacora) {}

    public function impedimentos(int $usuarioId): array
    {
        $vinculados = Operador::query()
            ->whereIn('proveedor_id', $this->proveedores($usuarioId))
            ->where('usuario_id', '!=', $usuarioId)
            ->where('estado', 'aprobado')
            ->exists();

        return $vinculados ? ['operadores_vinculados'] : [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $proveedores = $this->proveedores($usuarioId);
        $operadores = Operador::query()->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $disco = (string) config('proveedores.disco_documentos', 'local');
        $documentos = [];
        foreach ([[TipoSujeto::Proveedor->value, $proveedores], [TipoSujeto::Operador->value, $operadores]] as [$tipo, $ids]) {
            foreach (DB::table('prv_documentos')->where('sujeto_tipo', $tipo)->whereIn('sujeto_id', $ids)->get(['id', 'archivo_ref']) as $documento) {
                $this->almacen->borrar($documento->archivo_ref, $disco);
                DB::table('prv_documentos')->where('id', $documento->id)->delete();
                $documentos[] = (int) $documento->id;
            }
        }

        DB::table('prv_proveedores')->whereIn('id', $proveedores)->update([
            'razon_social' => __('seguridad.eliminacion.nombre_anonimo'),
            'documento_fiscal' => null,
            'telefono' => null,
        ]);

        DB::table('prv_operadores')->whereIn('id', $operadores)->update([
            'licencia_numero' => '-',
            'categoria_habilitacion' => '-',
        ]);

        // La bitácora copió esos valores al darlos de alta o cambiarlos: se redactan también ahí (ADR 0047, punto 6).
        $this->bitacora->registros('prv_proveedores', $proveedores);
        $this->bitacora->registros('prv_operadores', $operadores);
        $this->bitacora->registros('prv_documentos', $documentos);
    }

    /** @return list<int> */
    private function proveedores(int $usuarioId): array
    {
        return Proveedor::query()->where('usuario_titular_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }
}
