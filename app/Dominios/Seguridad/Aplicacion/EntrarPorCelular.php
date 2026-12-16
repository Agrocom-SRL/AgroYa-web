<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioApp;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\DB;

/**
 * Entrada a una cuenta existente solo con el celular verificado (ADR 0082, sección 4, etapa 2). El teléfono sale del
 * `token_de_verificacion` (un solo uso, atado a la app): si ese teléfono tiene cuenta del tipo de la app, en una sola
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
                ->whereNull('token_usado_en')
                ->where('token_vence_en', '>', now())
                ->lockForUpdate()
                ->first() ?? throw new TokenDeVerificacionInvalido;

            // El teléfono es único por tipo de cuenta (ADR 0046): un duplicado va al informe del panel y no se adivina. Una
            // sola cuenta con el número sin verificar sí entra (decisión del dueño, 2026-12-15): el código que llegó por
            // WhatsApp a ese número ya prueba que la persona lo tiene, y la cuenta queda verificada al abrir la sesión.
            $cuentas = SecUsuarioApp::query()
                ->where('telefono', $verificacion->telefono)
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

            if ($usuario->telefono_verificado_en === null) {
                $usuario->forceFill(['telefono_verificado_en' => now()])->save();
            }

            return ResultadoEntradaPorCelular::conSesion($usuario, $emision);
        });
    }
}
