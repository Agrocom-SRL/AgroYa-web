<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Seguridad\Contratos\CambioDeCorreo;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\RegistroNoDisponible;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDeRespaldoCambiado;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * La oficina cambia el correo de una cuenta de cliente o de proveedor (acompaña al ADR 0089). Con el mismo criterio que
 * {@see CambiarCelularDeCuenta}: el correo es único por tipo de cuenta, queda sin verificar hasta el próximo ingreso con
 * el código por correo y, si cambia, las sesiones abiertas de la cuenta se revocan. Si el correo anterior estaba
 * verificado, recibe {@see CorreoDeRespaldoCambiado}. La bitácora registra el cambio (quién y cuándo) sin el correo.
 */
final class CambiarCorreoDeCuenta implements CambioDeCorreo
{
    public function __construct(private readonly RevocarTokensDeCuenta $revocarTokens) {}

    public function actual(int $usuarioId): ?string
    {
        $correo = SecUser::query()->whereKey($usuarioId)->value('email');

        return is_string($correo) && $correo !== '' ? $correo : null;
    }

    public function cambiar(int $usuarioId, TipoCuenta $tipoCuenta, string $correo): bool
    {
        if (! $tipoCuenta->esDeApp()) {
            throw new InvalidArgumentException('El correo de una cuenta de panel no se cambia por acá.');
        }

        $normalizado = mb_strtolower(trim($correo));

        if (filter_var($normalizado, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('El correo no tiene un formato válido.');
        }

        $aviso = DB::transaction(function () use ($usuarioId, $tipoCuenta, $normalizado): ?array {
            // Un identificador vetado (ADR 0116) tampoco se toma cambiando el de otra cuenta.
            if (app(VetosDeCuentas::class)->estaVetado(null, $normalizado, null, null)) {
                throw new RegistroNoDisponible;
            }

            $cuenta = SecUser::query()->whereKey($usuarioId)->where('tipo_cuenta', $tipoCuenta->value)->lockForUpdate()->first()
                ?? throw new InvalidArgumentException('La cuenta no existe o no es de ese tipo.');

            $anterior = is_string($cuenta->email) && $cuenta->email !== '' ? $cuenta->email : null;

            if ($anterior !== null && mb_strtolower($anterior) === $normalizado) {
                return null;
            }

            $ocupado = SecUser::query()
                ->where('tipo_cuenta', $tipoCuenta->value)
                ->whereRaw('LOWER(email) = ?', [$normalizado])
                ->whereKeyNot($cuenta->id)
                ->exists();

            if ($ocupado) {
                throw new CuentaYaRegistrada($tipoCuenta);
            }

            $avisarA = $anterior !== null && ($cuenta->correo_verificado_en !== null || $cuenta->email_verificado_en !== null) ? $anterior : null;

            $cuenta->ocultarCorreoEnBitacora = true;
            $cuenta->forceFill(['email' => $normalizado, 'correo_verificado_en' => null, 'email_verificado_en' => null]);

            try {
                $cuenta->save();
            } catch (QueryException $excepcion) {
                // Carrera con otro alta o cambio del mismo correo: el índice único es la última defensa.
                if (IndiceUnico::violado($excepcion->getMessage(), IndiceUnico::SEC_USUARIOS_EMAIL_TIPO_CUENTA)) {
                    throw new CuentaYaRegistrada($tipoCuenta);
                }

                throw $excepcion;
            } finally {
                $cuenta->ocultarCorreoEnBitacora = false;
            }

            $this->revocarTokens->ejecutar($cuenta);

            return ['anterior' => $avisarA, 'nombre' => (string) $cuenta->name];
        });

        if ($aviso === null) {
            return false;
        }

        if ($aviso['anterior'] !== null) {
            Notification::route('mail', $aviso['anterior'])->notify(new CorreoDeRespaldoCambiado($aviso['nombre']));
        }

        return true;
    }
}
