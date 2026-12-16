<?php

namespace App\Dominios\Seguridad\Infraestructura\Firebase;

use App\Dominios\Seguridad\Contratos\VerificadorDeTokenDeFirebase;
use App\Dominios\Seguridad\Dominio\Excepciones\TokenDeFirebaseInvalido;

/**
 * Verificador de desarrollo (ADR 0087, enmienda del paso 3): con `FIREBASE_VERIFICADOR_FALSO=true` y APP_ENV `local` o
 * `testing`, acepta un token de la forma `prueba:+59171234567` y devuelve ese celular, sin red ni Firebase. Fuera de esos
 * entornos el contenedor nunca lo entrega, aunque la variable esté en verdadero.
 */
final class VerificadorDeTokenDeFirebaseFalso implements VerificadorDeTokenDeFirebase
{
    public const PREFIJO = 'prueba:';

    public function telefonoVerificado(string $idToken): string
    {
        $token = trim($idToken);

        if (! str_starts_with($token, self::PREFIJO) || preg_match('/^\+\d{8,15}$/', substr($token, strlen(self::PREFIJO))) !== 1) {
            throw new TokenDeFirebaseInvalido('falso');
        }

        return substr($token, strlen(self::PREFIJO));
    }

    public static function activo(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('verificacion.firebase.verificador_falso', false);
    }
}
