<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\ContactoVerificado;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Contratos\VerificacionPreviaDeTelefono;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\DB;

/**
 * El token de verificación de teléfono del registro (ADR 0071): un solo uso, vence a los 30 minutos y se guarda con hash.
 * Lo entrega {@see ConfirmarVerificacionDeCelular} una única vez y lo gasta el alta de la cuenta.
 */
final class TokensDeVerificacionDeTelefono implements VerificacionPreviaDeTelefono
{
    public static function hash(string $token): string
    {
        return hash_hmac('sha256', trim($token), (string) config('app.key'));
    }

    public function exigida(): bool
    {
        return (bool) config('verificacion.telefono_obligatoria_en_registro');
    }

    public function telefonoDelToken(?string $token): ?string
    {
        return $this->vigente($token)?->telefono;
    }

    public function exigirParaRegistro(?string $token, ?string $telefono): void
    {
        if ($token === null || trim($token) === '') {
            if ($this->exigida()) {
                throw new TokenDeVerificacionInvalido(TokenDeVerificacionInvalido::REQUERIDO);
            }

            return;
        }

        $propio = $this->telefonoDelToken($token);
        $pedido = $telefono === null ? null : NumeroDeTelefono::normalizar($telefono);

        // El teléfono de la cuenta sale del token: si el cuerpo trae otro, no es la verificación de este alta.
        if ($propio === null || $pedido !== $propio) {
            throw new TokenDeVerificacionInvalido;
        }
    }

    public function consumir(?string $token, int $usuarioId): void
    {
        if ($token === null || trim($token) === '') {
            return;
        }

        DB::transaction(function () use ($token, $usuarioId): void {
            $registro = SecVerificacionDeTelefono::query()
                ->where('token_hash', self::hash($token))
                ->whereNull('token_usado_en')
                ->where('token_vence_en', '>', now())
                ->lockForUpdate()
                ->first() ?? throw new TokenDeVerificacionInvalido;

            $registro->token_usado_en = now();
            $registro->save();

            SecUser::query()->whereKey($usuarioId)->update(['telefono_verificado_en' => now()]);
        });
    }

    /**
     * Canjea el token de la verificación por código (ADR 0082, 0087 y 0089): vale una sola vez, solo para la app con la que
     * se verificó el correo, y devuelve el correo al que quedó atado. Un token de celular (SMS retirado) o cualquier otro
     * caso es inválido.
     *
     * @throws TokenDeVerificacionInvalido
     */
    public function canjear(?string $token, string $app): ContactoVerificado
    {
        if ($token === null || trim($token) === '') {
            throw new TokenDeVerificacionInvalido(TokenDeVerificacionInvalido::REQUERIDO);
        }

        return DB::transaction(function () use ($token, $app): ContactoVerificado {
            $registro = SecVerificacionDeTelefono::query()
                ->where('token_hash', self::hash($token))
                ->where('app', $app)
                // Solo tokens de correo (ADR 0089): un token de celular verificado por SMS ya no crea cuentas.
                ->whereNotNull('correo')
                ->whereNull('token_usado_en')
                ->where('token_vence_en', '>', now())
                ->lockForUpdate()
                ->first() ?? throw new TokenDeVerificacionInvalido;

            $registro->token_usado_en = now();
            $registro->save();

            return new ContactoVerificado($registro->telefono, $registro->correo);
        });
    }

    private function vigente(?string $token): ?SecVerificacionDeTelefono
    {
        if ($token === null || trim($token) === '') {
            return null;
        }

        return SecVerificacionDeTelefono::query()
            ->where('token_hash', self::hash($token))
            ->whereNull('token_usado_en')
            ->where('token_vence_en', '>', now())
            ->first();
    }
}
