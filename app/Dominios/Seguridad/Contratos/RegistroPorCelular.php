<?php

namespace App\Dominios\Seguridad\Contratos;

use App\Dominios\Seguridad\Infraestructura\RegistroPorCelularDeSeguridad;
use Illuminate\Container\Attributes\Bind;

/**
 * Lo que el registro sin usuario ni contraseña necesita de Seguridad (ADR 0082): el interruptor del acceso por celular,
 * el canje del token de verificación, la marca del teléfono verificado y la apertura de la sesión del dispositivo.
 * `Solicitudes` y `Proveedores` lo piden por acá y nunca tocan las tablas ni los casos de uso de Seguridad.
 */
#[Bind(RegistroPorCelularDeSeguridad::class)]
interface RegistroPorCelular
{
    /** Si el acceso por celular está encendido (`VERIFICACION_CELULAR_ACTIVO`). */
    public function activo(): bool;

    /**
     * Gasta el token de la verificación (un solo uso, solo de la app dada) y devuelve el contacto al que estaba atado: el
     * celular E.164 o el correo (ADR 0087). Dentro de la transacción del registro: si esta falla, el gasto se deshace.
     *
     * @throws TokenDeVerificacionInvalido
     */
    public function canjear(?string $token, TipoCuenta $app): ContactoVerificado;

    /** Deja verificado en la cuenta el contacto que se probó con el código (`telefono_verificado_en` o `correo_verificado_en`). */
    public function marcarContactoVerificado(int $usuarioId, ContactoVerificado $contacto): void;

    /**
     * Guarda la aceptación de los términos y la privacidad hecha en la casilla del registro (ADR 0108): la cuenta no la
     * vuelve a ver. Sin versión de la app se anota la vigente.
     */
    public function aceptarDocumentosLegales(int $usuarioId, TipoCuenta $app, ?string $terminosVersion, ?string $privacidadVersion): void;

    /**
     * Abre la sesión de la cuenta recién creada y devuelve el cuerpo igual al de `POST /api/auth/token`
     * (`token`, `token_type`, `usuario`, `rol`, `dispositivo`, `eliminacion`, `legal_pendiente`).
     * Con un único rol vivo no hace falta `$rol`; si la cuenta nace con varios, `$rol` (nombre) es con el que opera el dispositivo.
     *
     * @return array<string, mixed>
     */
    public function abrirSesion(int $usuarioId, string $uuidDispositivo, ?string $nombreDispositivo, ?string $rol = null): array;
}
