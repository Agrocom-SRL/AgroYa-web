<?php

namespace App\Dominios\Proveedores\Infraestructura;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\EsperaDeCuenta;
use App\Dominios\Proveedores\Contratos\FichasDeProveedores;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\DatosCuenta;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;

/** Implementación del contrato de lectura de proveedores para `Flota` y la asignación. */
final class LecturaProveedoresEloquent implements FichasDeProveedores, LecturaProveedores
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

    public function proveedor(int $id): ?DatosProveedor
    {
        $proveedor = Proveedor::query()->find($id);

        return $proveedor === null ? null : $this->datos($proveedor);
    }

    public function porIds(array $ids): array
    {
        return Proveedor::withTrashed()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Proveedor $proveedor): array => [$proveedor->id => $this->datos($proveedor)])
            ->all();
    }

    public function proveedorDelTitular(int $usuarioId): ?DatosProveedor
    {
        $proveedor = Proveedor::query()->where('usuario_titular_id', $usuarioId)->first();

        return $proveedor === null ? null : $this->datos($proveedor);
    }

    public function proveedorPropio(): ?DatosProveedor
    {
        $proveedor = Proveedor::query()->where('tipo', TipoProveedor::Propio->value)->first();

        return $proveedor === null ? null : $this->datos($proveedor);
    }

    public function operador(int $id): ?DatosOperador
    {
        $operador = Operador::query()->find($id);

        return $operador === null ? null : $this->datosOperador($operador, $this->cuentas->porIds([$operador->usuario_id]));
    }

    public function registrosDeCuenta(int $usuarioId): array
    {
        return [
            'operadores' => array_map('intval', Operador::query()->where('usuario_id', $usuarioId)->pluck('id')->all()),
        ];
    }

    public function operadoresDe(int $proveedorId): array
    {
        $operadores = Operador::query()->where('proveedor_id', $proveedorId)->orderBy('id')->get();
        $cuentas = $this->cuentas->porIds($operadores->pluck('usuario_id')->all());

        return $operadores->map(fn (Operador $operador): DatosOperador => $this->datosOperador($operador, $cuentas))->all();
    }

    public function admitenAltas(): array
    {
        return Proveedor::query()
            ->whereIn('estado', [EstadoAprobacion::Pendiente->value, EstadoAprobacion::Aprobado->value])
            ->orderBy('nombre')
            ->pluck('nombre', 'id')
            ->all();
    }

    public function operadoresQueAdmiten(): array
    {
        $operadores = Operador::query()
            ->whereIn('estado', [EstadoAprobacion::Pendiente->value, EstadoAprobacion::Aprobado->value])
            ->orderBy('id')
            ->get();

        $nombres = $this->nombres($operadores->pluck('usuario_id')->all());

        $resultado = [];
        foreach ($operadores as $operador) {
            $resultado[$operador->id] = $nombres[$operador->usuario_id] ?? "#{$operador->usuario_id}";
        }

        return $resultado;
    }

    public function aprobadosDelGrupo(string $grupo): array
    {
        $proveedores = Proveedor::query()
            ->where('estado', EstadoAprobacion::Aprobado->value)
            ->when(
                $grupo === 'propio',
                fn ($consulta) => $consulta->where(fn ($interna) => $interna->where('tipo', TipoProveedor::Propio->value)->orWhere('es_de_agrocom', true)),
                fn ($consulta) => $consulta->where('tipo', '!=', TipoProveedor::Propio->value)->where('es_de_agrocom', false),
            )
            ->orderBy('id')
            ->get();

        return $proveedores->map(fn (Proveedor $proveedor): DatosProveedor => $this->datos($proveedor))->all();
    }

    public function usuariosDeAviso(int $proveedorId): array
    {
        $proveedor = Proveedor::query()->find($proveedorId);

        if ($proveedor === null) {
            return [];
        }

        $cuentas = Operador::query()
            ->where('proveedor_id', $proveedorId)
            ->where('estado', EstadoAprobacion::Aprobado->value)
            ->pluck('usuario_id')
            ->all();

        if ($proveedor->usuario_titular_id !== null) {
            array_unshift($cuentas, $proveedor->usuario_titular_id);
        }

        return array_values(array_unique(array_map('intval', $cuentas)));
    }

    public function usuariosParaAvisoDeNuevasSolicitudes(int $proveedorId): array
    {
        $proveedor = Proveedor::query()->find($proveedorId);

        if ($proveedor === null || ! ($proveedor->disponibilidad ?? Disponibilidad::Disponible)->recibeAvisos()) {
            return [];
        }

        $cuentas = [];

        if ($proveedor->usuario_titular_id !== null) {
            $cuentas[] = $proveedor->usuario_titular_id;
        }

        $operadores = Operador::query()
            ->where('proveedor_id', $proveedorId)
            ->where('estado', EstadoAprobacion::Aprobado->value)
            ->get();

        foreach ($operadores as $operador) {
            // El titular que también es operador (el independiente) se rige por el interruptor del proveedor.
            if ($operador->usuario_id !== $proveedor->usuario_titular_id && ($operador->disponibilidad ?? Disponibilidad::Disponible)->recibeAvisos()) {
                $cuentas[] = $operador->usuario_id;
            }
        }

        // Una cuenta en espera no recibe solicitudes nuevas (ADR 0066); sigue recibiendo los avisos de lo que ya negocia.
        $cuentas = array_filter($cuentas, fn (int $usuarioId): bool => $this->esperaDeLaCuenta($usuarioId) === null);

        return array_values(array_unique(array_map('intval', $cuentas)));
    }

    public function esperaDeLaCuenta(int $usuarioId): ?EsperaDeCuenta
    {
        $fichas = [
            Proveedor::query()->where('usuario_titular_id', $usuarioId)->first(),
            Operador::query()->where('usuario_id', $usuarioId)->first(),
        ];

        foreach ($fichas as $ficha) {
            if ($ficha?->en_espera_desde !== null) {
                return new EsperaDeCuenta($ficha->en_espera_desde->toIso8601String(), $ficha->en_espera_motivo);
            }
        }

        return null;
    }

    public function proveedorDeLaCuenta(int $usuarioId): ?DatosProveedor
    {
        $titular = $this->proveedorDelTitular($usuarioId);

        if ($titular !== null) {
            return $titular;
        }

        $operador = Operador::query()->where('usuario_id', $usuarioId)->first();

        return $operador === null ? null : $this->proveedor($operador->proveedor_id);
    }

    private function datos(Proveedor $proveedor): DatosProveedor
    {
        return new DatosProveedor(
            $proveedor->id,
            $proveedor->usuario_titular_id,
            $proveedor->tipo->value,
            $proveedor->nombre,
            $proveedor->estado->value,
            (string) $proveedor->calificacion_promedio,
            $proveedor->calificaciones_conteo,
            (string) $proveedor->tasa_aceptacion,
            (string) $proveedor->tasa_cancelacion,
            ($proveedor->disponibilidad ?? Disponibilidad::Disponible)->value,
            $proveedor->telefono,
            (bool) $proveedor->es_de_agrocom,
        );
    }

    /** @param  array<int, DatosCuenta>  $cuentas */
    private function datosOperador(Operador $operador, array $cuentas): DatosOperador
    {
        return new DatosOperador(
            $operador->id,
            $operador->proveedor_id,
            $operador->usuario_id,
            $cuentas[$operador->usuario_id]->nombre ?? "#{$operador->usuario_id}",
            $operador->estado->value,
            ($operador->disponibilidad ?? Disponibilidad::Disponible)->value,
            $operador->verificada_por_oficina_en !== null,
            $cuentas[$operador->usuario_id]->telefono ?? null,
        );
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nombres(array $ids): array
    {
        return array_map(static fn ($cuenta): string => $cuenta->nombre, $this->cuentas->porIds($ids));
    }
}
