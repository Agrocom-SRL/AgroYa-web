<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * La verificación del teléfono que precede al registro (ADR 0071). `Proveedores` y `Solicitudes` la piden por acá y nunca
 * tocan las tablas de Seguridad: el token que entregó la verificación con el código fija el teléfono de la cuenta y se
 * gasta una sola vez al crearla.
 */
interface VerificacionPreviaDeTelefono
{
    /** Si el registro exige el token (`verificacion.telefono_obligatoria_en_registro`). */
    public function exigida(): bool;

    /** El teléfono (E.164) al que pertenece un token vigente y sin usar, o `null` si no sirve. No lo gasta. */
    public function telefonoDelToken(?string $token): ?string;

    /**
     * Antes de crear la cuenta: sin token y sin obligación no hace nada; con token exige que sirva y que sea del teléfono dado.
     *
     * @throws TokenDeVerificacionInvalido
     */
    public function exigirParaRegistro(?string $token, ?string $telefono): void;

    /**
     * Al crear la cuenta, en su misma transacción: gasta el token y deja la cuenta con `telefono_verificado_en`.
     * Sin token no hace nada.
     *
     * @throws TokenDeVerificacionInvalido si entre tanto se gastó o venció.
     */
    public function consumir(?string $token, int $usuarioId): void;
}
