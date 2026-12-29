<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Seguridad\Contratos\CambioDeCelular;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\RegistroNoDisponible;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * La oficina cambia el celular de una cuenta de cliente o de proveedor (ADR 0082, enmienda del 2026-12-16). El
 * número es único por tipo de cuenta, queda sin verificar hasta el próximo ingreso por celular y, si cambia, las
 * sesiones abiertas de la cuenta se revocan: quien tenía el número anterior no sigue adentro. El cambio queda en la
 * bitácora por el observer de `SecUser` (antes y después del teléfono, con quién lo hizo).
 */
final class CambiarCelularDeCuenta implements CambioDeCelular
{
    public function __construct(private readonly RevocarTokensDeCuenta $revocarTokens) {}

    public function actual(int $usuarioId): ?string
    {
        $telefono = SecUser::query()->whereKey($usuarioId)->value('telefono');

        return is_string($telefono) ? $telefono : null;
    }

    public function cambiar(int $usuarioId, TipoCuenta $tipoCuenta, string $telefono): bool
    {
        if (! $tipoCuenta->esDeApp()) {
            throw new InvalidArgumentException('El celular de una cuenta de panel no se cambia por acá.');
        }

        $normalizado = NumeroDeTelefono::normalizar($telefono)
            ?? throw new InvalidArgumentException('El teléfono no tiene un formato válido.');

        return DB::transaction(function () use ($usuarioId, $tipoCuenta, $normalizado): bool {
            // Un identificador vetado (ADR 0116) tampoco se toma cambiando el de otra cuenta.
            if (app(VetosDeCuentas::class)->estaVetado($normalizado, null, null, null)) {
                throw new RegistroNoDisponible;
            }

            $cuenta = SecUser::query()->whereKey($usuarioId)->where('tipo_cuenta', $tipoCuenta->value)->lockForUpdate()->first()
                ?? throw new InvalidArgumentException('La cuenta no existe o no es de ese tipo.');

            if ($cuenta->telefono === $normalizado) {
                return false;
            }

            $ocupado = SecUser::query()
                ->where('tipo_cuenta', $tipoCuenta->value)
                ->where('telefono', $normalizado)
                ->whereKeyNot($cuenta->id)
                ->exists();

            if ($ocupado) {
                throw new CuentaYaRegistrada($tipoCuenta);
            }

            $cuenta->forceFill(['telefono' => $normalizado, 'telefono_verificado_en' => null]);

            try {
                $cuenta->save();
            } catch (QueryException $excepcion) {
                // Carrera con otro alta o cambio del mismo número: el índice único es la última defensa.
                if (IndiceUnico::violado($excepcion->getMessage(), IndiceUnico::SEC_USUARIOS_TELEFONO_TIPO_CUENTA)) {
                    throw new CuentaYaRegistrada($tipoCuenta);
                }

                throw $excepcion;
            }

            $this->revocarTokens->ejecutar($cuenta);

            return true;
        });
    }
}
