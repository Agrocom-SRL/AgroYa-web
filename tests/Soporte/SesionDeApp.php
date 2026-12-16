<?php

namespace Tests\Soporte;

use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;

/**
 * Token de dispositivo para una cuenta de app en las pruebas. Desde la etapa 3 del ADR 0082 las cuentas de app no
 * tienen usuario ni contraseña y la sesión se abre con `POST /api/sesion/por-celular` (cubierto en
 * `EntrarPorCelularTest`); las demás pruebas emiten el token con el mismo caso de uso que usa ese endpoint.
 */
final class SesionDeApp
{
    public static function token(SecUser|int|string $cuenta, string $uuidDispositivo = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31', ?int $idRol = null, ?string $nombreDispositivo = null): string
    {
        $usuario = match (true) {
            $cuenta instanceof SecUser => $cuenta,
            is_int($cuenta) => SecUser::query()->findOrFail($cuenta),
            default => SecUser::query()->where('username', $cuenta)->firstOrFail(),
        };

        $emision = app(EmitirTokenDispositivo::class)->ejecutar($usuario, $uuidDispositivo, $nombreDispositivo, $idRol);

        if ($emision->tokenPlano === null) {
            throw new \RuntimeException("La cuenta {$usuario->id} necesita elegir el rol para abrir sesión.");
        }

        return $emision->tokenPlano;
    }
}
