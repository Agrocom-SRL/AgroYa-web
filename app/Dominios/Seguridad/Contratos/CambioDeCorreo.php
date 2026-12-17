<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * La oficina carga o corrige el correo de una cuenta de app desde el panel (acompaña al ADR 0089: el acceso a las apps
 * es solo con el código por correo). Una cuenta sin correo, o con uno equivocado, no tiene cómo entrar. `Proveedores` y
 * `Solicitudes` lo piden por este contrato y nunca tocan `sec_usuarios`.
 */
interface CambioDeCorreo
{
    /** El correo de la cuenta, en minúsculas, o `null` si no tiene uno. */
    public function actual(int $usuarioId): ?string;

    /**
     * Guarda el correo en minúsculas y lo deja sin verificar: el primer ingreso con el código enviado a ese correo lo
     * verifica. Si el correo cambia, se revocan las sesiones abiertas de la cuenta en sus dispositivos y, si el anterior
     * estaba verificado, se le avisa. El cambio queda en la bitácora, sin el correo.
     *
     * @return bool `false` si la cuenta ya tenía ese mismo correo: no se toca nada.
     *
     * @throws CuentaYaRegistrada si otra cuenta del mismo tipo ya tiene ese correo.
     * @throws \InvalidArgumentException si la cuenta no es de ese tipo.
     */
    public function cambiar(int $usuarioId, TipoCuenta $tipoCuenta, string $correo): bool;
}
