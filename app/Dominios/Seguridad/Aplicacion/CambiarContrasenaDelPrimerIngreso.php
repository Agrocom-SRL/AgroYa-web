<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\Excepciones\ContrasenaActualIncorrecta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\Hash;

/**
 * Cambio obligatorio de contraseña del primer ingreso al panel web (ADR 0083): exige la contraseña actual, guarda la
 * nueva, marca `contrasena_cambiada_en` y cierra las otras sesiones de la cuenta. Que la nueva sea distinta de la actual
 * y de la contraseña de carga (`0000`) lo validan el formulario y este caso de uso.
 */
final class CambiarContrasenaDelPrimerIngreso
{
    public function __construct(private readonly CerrarOtrasSesiones $cerrarOtrasSesiones) {}

    public function ejecutar(SecUser $usuario, string $idSesionActual, string $passwordActual, string $passwordNueva): SecUser
    {
        if ($usuario->password === null || ! Hash::check($passwordActual, $usuario->password)) {
            throw ContrasenaActualIncorrecta::porIntento();
        }

        $usuario->password = $passwordNueva;
        $usuario->contrasena_cambiada_en = now();
        $usuario->updated_by = $usuario->id;
        $usuario->save();

        $this->cerrarOtrasSesiones->ejecutar($usuario, 'interno', $idSesionActual, $passwordNueva);

        return $usuario->refresh();
    }
}
