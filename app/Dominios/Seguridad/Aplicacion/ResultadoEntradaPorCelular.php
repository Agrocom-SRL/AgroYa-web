<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;

/** Resultado de {@see EntrarPorCelular}: la sesión abierta o el motivo por el que no se abrió (el token sigue sin gastar). */
final readonly class ResultadoEntradaPorCelular
{
    public const SESION = 'sesion';

    public const SIN_CUENTA = 'sin_cuenta';

    public const EN_CONFLICTO = 'telefono_en_conflicto';

    public const DESHABILITADA = 'cuenta_deshabilitada';

    public const ELEGIR_ROL = 'elegir_rol';

    private function __construct(
        public string $resultado,
        public ?SecUser $usuario = null,
        public ?ResultadoEmisionToken $emision = null,
    ) {}

    public static function conSesion(SecUser $usuario, ResultadoEmisionToken $emision): self
    {
        return new self(self::SESION, $usuario, $emision);
    }

    public static function sinCuenta(): self
    {
        return new self(self::SIN_CUENTA);
    }

    public static function enConflicto(): self
    {
        return new self(self::EN_CONFLICTO);
    }

    public static function deshabilitada(): self
    {
        return new self(self::DESHABILITADA);
    }

    public static function elegirRol(ResultadoEmisionToken $emision): self
    {
        return new self(self::ELEGIR_ROL, null, $emision);
    }
}
