<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Lo que `Flota` (y `Negociacion`) necesita saber de proveedores y
 * operadores sin importar sus modelos (ADR 0003, regla 2).
 */
interface LecturaProveedores
{
    public function proveedor(int $id): ?DatosProveedor;

    /** El proveedor del que la cuenta es titular (una cuenta es titular de uno como máximo). */
    public function proveedorDelTitular(int $usuarioId): ?DatosProveedor;

    /**
     * Proveedores que todavía admiten altas (pendientes o aprobados), por razón social:
     * lo que ofrece un selector al registrar a mano un dron.
     *
     * @return array<int, string> id => razón social
     */
    public function admitenAltas(): array;

    /**
     * Operadores que pueden recibir altas de drones (pendientes o aprobados), por nombre de persona:
     * lo que ofrece un selector al registrar a mano un dron. Solo operadores vivos, no proveedores.
     *
     * @return array<int, string> id => nombre de persona
     */
    public function operadoresQueAdmiten(): array;

    /** El proveedor Agrocom (único, tipo `propio`), si ya existe. */
    public function proveedorPropio(): ?DatosProveedor;

    public function operador(int $id): ?DatosOperador;

    /**
     * Ids de los registros de operador de una cuenta. El equipo de flota los
     * referencia por esos ids; la app de campo conoce a la persona por su cuenta.
     *
     * @return array{operadores: list<int>}
     */
    public function registrosDeCuenta(int $usuarioId): array;

    /**
     * Operadores vivos de un proveedor.
     *
     * @return list<DatosOperador>
     */
    public function operadoresDe(int $proveedorId): array;

    /**
     * Proveedores aprobados de un grupo: `propio` (Agrocom: el proveedor `propio` y las cuentas del equipo, ADR 0119) o
     * `tercero` (todos los demás). Cada proveedor está en un solo grupo. Lo usa `Negociacion` para avisar de una
     * solicitud nueva; filtrar por equipo apto le toca a `Flota`.
     *
     * @return list<DatosProveedor>
     */
    public function aprobadosDelGrupo(string $grupo): array;

    /**
     * Cuentas a las que se avisa de una oferta o de un asunto del proveedor: el
     * titular y las de sus operadores aprobados, sin repetir.
     *
     * @return list<int>
     */
    public function usuariosDeAviso(int $proveedorId): array;

    /**
     * Cuentas a las que se avisa de una NUEVA solicitud (ADR 0045, punto 8): solo las que tienen su
     * interruptor en `disponible` y, si son operadores de una empresa, también el de su empresa. Con la
     * empresa en `ocupado` o `en_trabajo` no recibe ningún operador suyo; con un operador en ese estado
     * se silencia solo a él. A diferencia de {@see usuariosDeAviso()} (ofertas y asuntos del
     * proveedor, que llegan siempre), no incluye a quien no puede tomar trabajo nuevo.
     *
     * @return list<int>
     */
    public function usuariosParaAvisoDeNuevasSolicitudes(int $proveedorId): array;

    /** El proveedor al que pertenece la cuenta: el que titula o el de su registro de operador. */
    public function proveedorDeLaCuenta(int $usuarioId): ?DatosProveedor;

    /**
     * La marca «en espera» de la cuenta (ADR 0066), si un administrador se la puso a su ficha de titular o a la de operador: no recibe
     * solicitudes nuevas ni ofrece sobre ellas. Lo demás sigue igual. `null` si no está en espera.
     */
    public function esperaDeLaCuenta(int $usuarioId): ?EsperaDeCuenta;
}
