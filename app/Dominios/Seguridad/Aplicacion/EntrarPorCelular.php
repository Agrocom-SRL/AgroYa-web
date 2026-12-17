<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioApp;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\DB;

/**
 * Entrada a una cuenta existente con el correo verificado (ADR 0087 y 0089; el SMS se retiró). El contacto sale del
 * `token_de_verificacion` (un solo uso, atado a la app): si ese contacto tiene cuenta del tipo de la app, en una sola
 * transacción se gasta el token y se emite el token del dispositivo. Sin cuenta, con el teléfono en dos cuentas de la app, con la
 * cuenta deshabilitada o si hay que elegir el rol, el token NO se gasta: la app sigue con el mismo.
 */
final class EntrarPorCelular
{
    public function __construct(private readonly EmitirTokenDispositivo $emitirToken) {}

    /**
     * @throws TokenDeVerificacionInvalido si el token no existe, venció, ya se usó o es de otra app.
     */
    public function ejecutar(?string $token, TipoCuenta $app, string $uuidDispositivo, ?string $nombreDispositivo, ?int $idRol): ResultadoEntradaPorCelular
    {
        if ($token === null || trim($token) === '') {
            throw new TokenDeVerificacionInvalido(TokenDeVerificacionInvalido::REQUERIDO);
        }

        return DB::transaction(function () use ($token, $app, $uuidDispositivo, $nombreDispositivo, $idRol): ResultadoEntradaPorCelular {
            $verificacion = SecVerificacionDeTelefono::query()
                ->where('token_hash', TokensDeVerificacionDeTelefono::hash($token))
                ->where('app', $app->value)
                // Solo tokens de correo (ADR 0089): un token de celular verificado por SMS ya no abre sesión.
                ->whereNotNull('correo')
                ->whereNull('token_usado_en')
                ->where('token_vence_en', '>', now())
                ->lockForUpdate()
                ->first() ?? throw new TokenDeVerificacionInvalido;

            // Se busca la cuenta por su correo, único por tipo de cuenta (ADR 0087): un duplicado no se adivina. Una cuenta con
            // el correo sin verificar (p. ej. cargado por la oficina) sí entra: el código que llegó a ese correo prueba que la
            // persona lo tiene, y el correo queda verificado al abrir la sesión (ADR 0089). La rama de celular queda por
            // tokens emitidos antes del retiro del SMS, que la consulta ya excluye.
            $porCorreo = $verificacion->correo !== null;
            $cuentas = SecUsuarioApp::query()
                ->where($porCorreo ? 'email' : 'telefono', $porCorreo ? $verificacion->correo : $verificacion->telefono)
                ->where('tipo_cuenta', $app->value)
                ->limit(2)
                ->get();

            if ($cuentas->isEmpty()) {
                return ResultadoEntradaPorCelular::sinCuenta();
            }

            $usuario = $cuentas->first();

            if ($cuentas->count() > 1) {
                return ResultadoEntradaPorCelular::enConflicto();
            }

            // Igual que `POST /api/auth/token`: una cuenta deshabilitada no abre sesión.
            if (! $usuario->state) {
                return ResultadoEntradaPorCelular::deshabilitada();
            }

            $emision = $this->emitirToken->ejecutar($usuario, $uuidDispositivo, $nombreDispositivo, $idRol);

            if ($emision->requiereSeleccionDeRol) {
                return ResultadoEntradaPorCelular::elegirRol($emision);
            }

            $verificacion->token_usado_en = now();
            $verificacion->save();

            $marca = $porCorreo ? 'correo_verificado_en' : 'telefono_verificado_en';

            if ($usuario->{$marca} === null) {
                $usuario->forceFill([$marca => now()])->save();
            }

            return ResultadoEntradaPorCelular::conSesion($usuario, $emision);
        });
    }
}
