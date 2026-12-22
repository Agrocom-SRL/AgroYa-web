<?php

namespace Tests\Soporte;

use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\EsperaDeCuenta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;

/**
 * `LecturaProveedores` con datos controlados por la prueba: la cuenta titular de
 * cada proveedor es su `usuarioTitularId`; los operadores se dan por separado.
 */
final class ProveedoresFalsos implements LecturaProveedores
{
    /**
     * @param  array<int, DatosProveedor>  $proveedores
     * @param  array<int, DatosOperador>  $operadores
     */
    public function __construct(
        private readonly array $proveedores,
        private readonly array $operadores = [],
        /** @var array<int, EsperaDeCuenta> cuentas «en espera» (ADR 0066), por id de cuenta */
        public array $enEspera = [],
    ) {}

    public function proveedor(int $id): ?DatosProveedor
    {
        return $this->proveedores[$id] ?? null;
    }

    public function admitenAltas(): array
    {
        return [];
    }

    public function operadoresQueAdmiten(): array
    {
        $resultado = [];
        foreach ($this->operadores as $operador) {
            if (in_array($operador->estado, ['pendiente', 'aprobado'], true)) {
                $resultado[$operador->id] = $operador->nombre;
            }
        }

        return $resultado;
    }

    public function proveedorDelTitular(int $usuarioId): ?DatosProveedor
    {
        foreach ($this->proveedores as $proveedor) {
            if ($proveedor->usuarioTitularId === $usuarioId) {
                return $proveedor;
            }
        }

        return null;
    }

    public function proveedorPropio(): ?DatosProveedor
    {
        foreach ($this->proveedores as $proveedor) {
            if ($proveedor->tipo === 'propio') {
                return $proveedor;
            }
        }

        return null;
    }

    public function operador(int $id): ?DatosOperador
    {
        return $this->operadores[$id] ?? null;
    }

    public function registrosDeCuenta(int $usuarioId): array
    {
        return [
            'operadores' => array_values(array_map(fn (DatosOperador $p): int => $p->id, array_filter($this->operadores, fn (DatosOperador $p): bool => $p->usuarioId === $usuarioId))),
        ];
    }

    public function operadoresDe(int $proveedorId): array
    {
        return array_values(array_filter($this->operadores, fn (DatosOperador $p): bool => $p->proveedorId === $proveedorId));
    }

    public function aprobadosDelGrupo(string $grupo): array
    {
        return array_values(array_filter(
            $this->proveedores,
            fn (DatosProveedor $p): bool => $p->estaAprobado() && (($grupo === 'propio') === ($p->tipo === 'propio')),
        ));
    }

    public function usuariosDeAviso(int $proveedorId): array
    {
        $titular = $this->proveedores[$proveedorId]->usuarioTitularId ?? null;
        $operadores = array_map(fn (DatosOperador $p): int => $p->usuarioId, $this->operadoresDe($proveedorId));

        return array_values(array_unique(array_filter([$titular, ...$operadores])));
    }

    public function usuariosParaAvisoDeNuevasSolicitudes(int $proveedorId): array
    {
        $proveedor = $this->proveedores[$proveedorId] ?? null;

        if ($proveedor === null || $proveedor->disponibilidad !== 'disponible') {
            return [];
        }

        $cuentas = $proveedor->usuarioTitularId === null ? [] : [$proveedor->usuarioTitularId];

        foreach ($this->operadoresDe($proveedorId) as $operador) {
            if ($operador->usuarioId !== $proveedor->usuarioTitularId && $operador->disponibilidad === 'disponible') {
                $cuentas[] = $operador->usuarioId;
            }
        }

        return array_values(array_unique($cuentas));
    }

    public function proveedorDeLaCuenta(int $usuarioId): ?DatosProveedor
    {
        $titular = $this->proveedorDelTitular($usuarioId);

        if ($titular !== null) {
            return $titular;
        }

        foreach ($this->operadores as $operador) {
            if ($operador->usuarioId === $usuarioId) {
                return $this->proveedores[$operador->proveedorId] ?? null;
            }
        }

        return null;
    }

    public function esperaDeLaCuenta(int $usuarioId): ?EsperaDeCuenta
    {
        return $this->enEspera[$usuarioId] ?? null;
    }
}
