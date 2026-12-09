<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\SujetoCalificacion;
use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Solicitudes\Contratos\ReputacionDeClientes;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Calificaciones aporta a la eliminación de una cuenta (ADR 0047, punto 6): de las calificaciones que la cuenta dio y
 * de las que recibió (como cliente, como proveedor del que es titular o como operador) se conservan el puntaje y las
 * etiquetas, que sostienen la reputación y el historial de las otras partes, y se borra el comentario libre, también de la
 * bitácora. El autor y el sujeto quedan como «Cuenta eliminada». No impide nada ni hace nada al pedirla.
 */
final class EliminacionDeCalificaciones implements ParticipanteDeEliminacion
{
    public function __construct(
        private readonly ReputacionDeClientes $clientes,
        private readonly LecturaProveedores $proveedores,
        private readonly RedactarBitacora $bitacora,
    ) {}

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $ids = DB::table('cal_calificaciones')
            ->where(function ($consulta) use ($usuarioId): void {
                $consulta->where('autor_usuario_id', $usuarioId);

                foreach ($this->sujetos($usuarioId) as $tipo => $sujetos) {
                    if ($sujetos !== []) {
                        $consulta->orWhere(static fn ($sujeto) => $sujeto->where('sujeto_tipo', $tipo)->whereIn('sujeto_id', $sujetos));
                    }
                }
            })
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($ids === []) {
            return;
        }

        DB::table('cal_calificaciones')->whereIn('id', $ids)->whereNotNull('comentario')->update(['comentario' => null]);
        $this->bitacora->registros('cal_calificaciones', $ids, ['comentario']);
    }

    /** @return array<string, list<int>> tipo de sujeto => ids de lo que la cuenta es como sujeto calificable */
    private function sujetos(int $usuarioId): array
    {
        $cliente = $this->clientes->clienteDeLaCuenta($usuarioId);
        $proveedor = $this->proveedores->proveedorDelTitular($usuarioId);

        return [
            SujetoCalificacion::Cliente->value => $cliente === null ? [] : [$cliente],
            SujetoCalificacion::Proveedor->value => $proveedor === null ? [] : [$proveedor->id],
            SujetoCalificacion::Operador->value => $this->proveedores->registrosDeCuenta($usuarioId)['operadores'],
        ];
    }
}
