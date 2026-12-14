<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Informe de solo lectura (P1 del ADR 0082): las cuentas de las apps (`cliente` y `proveedor`, nunca `panel`) que
 * impedirían encender la entrada por celular. Tres problemas, que una misma cuenta puede tener a la vez:
 * sin teléfono, teléfono sin verificar (`telefono_verificado_en` nulo) y conflicto (dos o más cuentas del mismo tipo
 * sin baja con el mismo teléfono). No modifica nada: depurar es decisión del administrador, cuenta por cuenta.
 *
 * Los enlaces a la ficha se resuelven por consulta directa (ADR 0003, regla 3): el cliente por `sol_clientes.usuario_id`
 * y el proveedor por `prv_proveedores.usuario_titular_id`; un operador que no es titular queda sin enlace.
 */
final class InformeCuentasSinTelefono
{
    public const SIN_TELEFONO = 'sin_telefono';

    public const SIN_VERIFICAR = 'sin_verificar';

    public const CONFLICTO = 'conflicto';

    public const PROBLEMAS = [self::SIN_TELEFONO, self::SIN_VERIFICAR, self::CONFLICTO];

    /**
     * @return array{
     *     resumen: array<string, array{total: int, sin_telefono: int, sin_verificar: int, conflicto: int, con_problemas: int}>,
     *     cuentas: LengthAwarePaginator<int, object>
     * }
     */
    public function ejecutar(?string $problema = null, int $porPagina = 20, ?string $busqueda = null): array
    {
        $problema = in_array($problema, self::PROBLEMAS, true) ? $problema : null;

        $filas = $this->base()
            ->selectRaw('u.tipo_cuenta')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN '.$this->sinTelefono().' THEN 1 ELSE 0 END) as sin_telefono')
            ->selectRaw('SUM(CASE WHEN '.$this->sinVerificar().' THEN 1 ELSE 0 END) as sin_verificar')
            ->selectRaw('SUM(CASE WHEN '.$this->enConflicto().' THEN 1 ELSE 0 END) as conflicto')
            ->selectRaw('SUM(CASE WHEN '.$this->conAlgunProblema().' THEN 1 ELSE 0 END) as con_problemas')
            ->groupBy('u.tipo_cuenta')
            ->get()
            ->keyBy('tipo_cuenta');

        $resumen = [];
        foreach ([TipoCuenta::Cliente, TipoCuenta::Proveedor] as $tipo) {
            $fila = $filas->get($tipo->value);
            $resumen[$tipo->value] = [
                'total' => (int) ($fila->total ?? 0),
                'sin_telefono' => (int) ($fila->sin_telefono ?? 0),
                'sin_verificar' => (int) ($fila->sin_verificar ?? 0),
                'conflicto' => (int) ($fila->conflicto ?? 0),
                'con_problemas' => (int) ($fila->con_problemas ?? 0),
            ];
        }

        $consulta = $this->base()
            ->whereRaw($problema === null ? $this->conAlgunProblema() : match ($problema) {
                self::SIN_TELEFONO => $this->sinTelefono(),
                self::SIN_VERIFICAR => $this->sinVerificar(),
                default => $this->enConflicto(),
            })
            ->when($busqueda !== null && trim($busqueda) !== '', function (Builder $q) use ($busqueda): void {
                $patron = '%'.addcslashes(trim($busqueda), '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('u.name', 'like', $patron)
                    ->orWhere('u.username', 'like', $patron)
                    ->orWhere('u.telefono', 'like', $patron));
            })
            ->select('u.id', 'u.name', 'u.username', 'u.tipo_cuenta', 'u.telefono', 'u.telefono_verificado_en')
            ->selectRaw($this->sinTelefono().' as sin_telefono')
            ->selectRaw($this->sinVerificar().' as sin_verificar')
            ->selectRaw($this->enConflicto().' as conflicto')
            ->selectSub(
                DB::table('sol_clientes as c')->select('c.id')->whereColumn('c.usuario_id', 'u.id')->whereNull('c.deleted_at')->limit(1),
                'cliente_id',
            )
            ->selectSub(
                DB::table('prv_proveedores as p')->select('p.id')->whereColumn('p.usuario_titular_id', 'u.id')->whereNull('p.deleted_at')->limit(1),
                'proveedor_id',
            )
            ->orderBy('u.tipo_cuenta')
            ->orderBy('u.name')
            ->orderBy('u.id');

        /** @var LengthAwarePaginator<int, object> $cuentas */
        $cuentas = $consulta->paginate($porPagina)->withQueryString();
        $cuentas->getCollection()->transform(function (object $fila): object {
            $fila->sin_telefono = (bool) $fila->sin_telefono;
            $fila->sin_verificar = (bool) $fila->sin_verificar;
            $fila->conflicto = (bool) $fila->conflicto;

            return $fila;
        });

        return ['resumen' => $resumen, 'cuentas' => $cuentas];
    }

    private function base(): Builder
    {
        return DB::table('sec_usuarios as u')
            ->whereIn('u.tipo_cuenta', [TipoCuenta::Cliente->value, TipoCuenta::Proveedor->value])
            ->whereNull('u.deleted_at');
    }

    private function sinTelefono(): string
    {
        return "(u.telefono IS NULL OR u.telefono = '')";
    }

    private function sinVerificar(): string
    {
        return "(u.telefono IS NOT NULL AND u.telefono <> '' AND u.telefono_verificado_en IS NULL)";
    }

    private function enConflicto(): string
    {
        return "(u.telefono IS NOT NULL AND u.telefono <> '' AND EXISTS ("
            .'SELECT 1 FROM sec_usuarios o WHERE o.tipo_cuenta = u.tipo_cuenta AND o.telefono = u.telefono '
            .'AND o.id <> u.id AND o.deleted_at IS NULL))';
    }

    private function conAlgunProblema(): string
    {
        return '('.$this->sinTelefono().' OR '.$this->sinVerificar().' OR '.$this->enConflicto().')';
    }
}
