<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * La oficina carga o corrige el celular de una cuenta de app desde el panel (ADR 0082, enmienda del 2026-12-16):
 * el celular es el único modo de entrar a las apps, así que una cuenta sin él, o con uno equivocado, no tiene
 * cómo entrar. `Proveedores` y `Solicitudes` lo piden por este contrato y nunca tocan `sec_usuarios`.
 */
interface CambioDeCelular
{
    /** El celular de la cuenta, en E.164, o `null` si no tiene uno. */
    public function actual(int $usuarioId): ?string;

    /**
     * Guarda el celular normalizado (E.164) y lo deja sin verificar: el primer ingreso por
     * `POST /api/sesion/por-celular` lo verifica. Si el número cambia, se revocan las sesiones
     * abiertas de la cuenta en sus dispositivos. El cambio queda en la bitácora.
     *
     * @return bool `false` si la cuenta ya tenía ese mismo número: no se toca nada.
     *
     * @throws CuentaYaRegistrada si otra cuenta del mismo tipo ya tiene ese celular.
     * @throws \InvalidArgumentException si el celular no es válido o la cuenta no es de ese tipo.
     */
    public function cambiar(int $usuarioId, TipoCuenta $tipoCuenta, string $telefono): bool;
}
