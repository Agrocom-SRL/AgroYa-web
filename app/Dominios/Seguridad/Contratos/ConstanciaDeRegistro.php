<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Lo que la persona declara y acepta al registrarse desde la app (ADR 0046, punto 31; `tiendas-y-privacidad.md` 1.8):
 * la versión de los términos y la de la política de privacidad que la app le mostró, y que es mayor de 18 años. Solo
 * la trae el autorregistro: las altas de la oficina y del encargado de una empresa no la tienen.
 */
final readonly class ConstanciaDeRegistro
{
    public function __construct(
        public string $terminosVersion,
        public string $privacidadVersion,
        public TipoCuenta $app,
        public ?string $uuidDispositivo = null,
        /** El token de la verificación del teléfono por WhatsApp (ADR 0071); la cuenta nace con el teléfono verificado. */
        public ?string $tokenDeVerificacion = null,
    ) {}

    /**
     * Arma la constancia desde los datos ya validados del registro (`acepta_terminos_version`,
     * `acepta_privacidad_version`, `uuid_dispositivo`). `mayor_de_edad` ya lo exigió la validación.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function desdeRegistro(array $datos, TipoCuenta $app): self
    {
        return new self(
            (string) $datos['acepta_terminos_version'],
            (string) $datos['acepta_privacidad_version'],
            $app,
            isset($datos['uuid_dispositivo']) ? (string) $datos['uuid_dispositivo'] : null,
            isset($datos['token_de_verificacion']) ? (string) $datos['token_de_verificacion'] : null,
        );
    }
}
