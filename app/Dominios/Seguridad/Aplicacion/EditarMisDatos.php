<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\Excepciones\ContrasenaActualIncorrecta;
use App\Dominios\Seguridad\Dominio\Excepciones\DemasiadosIntentosDeContrasena;
use App\Dominios\Seguridad\Dominio\Excepciones\EdicionDeDatosNoPermitida;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDeRespaldoCambiado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Editar los datos propios de la cuenta (`PATCH /api/cuenta/mis-datos`): nombres y apellidos mientras la identidad no esté
 * verificada, y el correo de respaldo con la contraseña actual (es el canal de recuperación). El alcance es la cuenta del token;
 * lo que se puede editar lo dice {@see ConsultarMisDatos} (una sola fuente). Solo toca a la persona de la cuenta, nunca a la
 * empresa. El correo anterior recibe un aviso; ni el correo ni la contraseña se escriben en la bitácora ni en logs.
 */
final class EditarMisDatos
{
    private const MAXIMO_FALLOS = 5;

    private const VENTANA_SEGUNDOS = 900;

    public function __construct(private readonly ConsultarMisDatos $consulta) {}

    /**
     * @param  array{nombres?: string, apellidos?: string, correo_respaldo?: string, password?: string}  $cambios
     * @return array<string, mixed>|null los datos ya actualizados (los de {@see ConsultarMisDatos}), `null` si la cuenta no es de app.
     *
     * @throws EdicionDeDatosNoPermitida
     * @throws ContrasenaActualIncorrecta
     * @throws DemasiadosIntentosDeContrasena
     */
    public function ejecutar(SecUser $cuenta, array $cambios): ?array
    {
        $actuales = $this->consulta->ejecutar($cuenta);

        if ($actuales === null) {
            return null;
        }

        $edicion = $actuales['edicion'];

        foreach (['nombres', 'apellidos'] as $campo) {
            if (array_key_exists($campo, $cambios) && ! $edicion[$campo]['editable']) {
                throw new EdicionDeDatosNoPermitida($campo, (string) $edicion[$campo]['motivo']);
            }
        }

        $correoNuevo = $cambios['correo_respaldo'] ?? null;

        if ($correoNuevo !== null) {
            $this->confirmarContrasena($cuenta, $cambios['password'] ?? null);
        }

        $correoAnterior = $cuenta->email;

        DB::transaction(function () use ($cuenta, $cambios, $correoNuevo, $correoAnterior): void {
            $this->guardarNombre($cuenta, $cambios);

            if ($correoNuevo !== null && $correoNuevo !== $correoAnterior) {
                $cuenta->ocultarCorreoEnBitacora = true;
                $cuenta->email = $correoNuevo;
                $cuenta->email_verificado_en = null;
                $cuenta->updated_by = $cuenta->id;
                $cuenta->save();
                $cuenta->ocultarCorreoEnBitacora = false;
            }
        });

        if ($correoNuevo !== null && $correoNuevo !== $correoAnterior && $correoAnterior !== null && $correoAnterior !== '') {
            Notification::route('mail', $correoAnterior)->notify(new CorreoDeRespaldoCambiado((string) $cuenta->name));
        }

        return $this->consulta->ejecutar($cuenta->refresh());
    }

    /** @param  array<string, mixed>  $cambios */
    private function guardarNombre(SecUser $cuenta, array $cambios): void
    {
        if (! array_key_exists('nombres', $cambios) && ! array_key_exists('apellidos', $cambios)) {
            return;
        }

        $persona = SecPersona::query()->findOrFail($cuenta->persona_id);
        $persona->nombres = $cambios['nombres'] ?? $persona->nombres;
        $persona->apellidos = $cambios['apellidos'] ?? $persona->apellidos;
        $persona->updated_by = $cuenta->id;
        $persona->save();

        // El nombre para mostrar de la cuenta sigue al de la persona.
        $cuenta->name = trim($persona->nombres.' '.$persona->apellidos);
        $cuenta->updated_by = $cuenta->id;
        $cuenta->save();
    }

    /** @throws ContrasenaActualIncorrecta|DemasiadosIntentosDeContrasena */
    private function confirmarContrasena(SecUser $cuenta, ?string $password): void
    {
        $clave = 'mis-datos-contrasena:'.$cuenta->id;

        if (RateLimiter::tooManyAttempts($clave, self::MAXIMO_FALLOS)) {
            throw new DemasiadosIntentosDeContrasena(RateLimiter::availableIn($clave));
        }

        if ($password === null || $password === '' || ! Hash::check($password, $cuenta->password)) {
            RateLimiter::hit($clave, self::VENTANA_SEGUNDOS);

            throw ContrasenaActualIncorrecta::porIntento();
        }

        RateLimiter::clear($clave);
    }
}
