<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\VerificadorDeTokenDeFirebase;
use App\Dominios\Seguridad\Dominio\Excepciones\TokenDeFirebaseInvalido;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Canjea el ID token de Firebase Phone Auth por el `token_de_verificacion` de la API (ADR 0087, enmienda del paso 3): el
 * mismo que entrega {@see ConfirmarVerificacionDeCelular}, atado al celular que Firebase probó y a la app, así que el
 * ingreso y los registros no cambian. Deja una verificación ya confirmada en `sec_verificaciones_telefono` (canal `sms`)
 * sin código propio: el `codigo_hash` es aleatorio y nunca acierta. No revela si el celular tiene cuenta.
 */
final class CanjearTokenDeFirebase
{
    public function __construct(private readonly VerificadorDeTokenDeFirebase $verificador) {}

    /**
     * El celular normalizado del ID token, sin canjearlo (para el límite por teléfono antes de emitir nada).
     *
     * @throws TokenDeFirebaseInvalido
     */
    public function telefono(string $idToken): string
    {
        return NumeroDeTelefono::normalizar($this->verificador->telefonoVerificado($idToken))
            ?? throw new TokenDeFirebaseInvalido('telefono');
    }

    /**
     * @param  string  $telefono  el que devolvió {@see telefono()}.
     * @return array{token_de_verificacion: string, token_vence_en: CarbonInterface}
     */
    public function emitir(string $telefono, string $app): array
    {
        if (! in_array($app, IniciarVerificacionDeCelular::APPS, true)) {
            throw new InvalidArgumentException('App inválida.');
        }

        $token = Str::random(40);
        $vence = now()->addMinutes((int) config('verificacion.celular.token_vigencia_minutos', 30));
        SecVerificacionDeTelefono::query()->create([
            'uuid' => (string) Str::uuid(),
            'telefono' => $telefono,
            'app' => $app,
            'codigo_hash' => hash('sha256', Str::random(64)),
            'intentos' => 0,
            'canal' => CanalDeCodigo::Sms->value,
            'enviada_en' => now(),
            'reenviar_en' => now(),
            'vence_en' => now()->addMinutes((int) config('verificacion.celular.vigencia_minutos', 10)),
            'verificada_en' => now(),
            'token_hash' => TokensDeVerificacionDeTelefono::hash($token),
            'token_vence_en' => $vence,
            'token_entregado_en' => now(),
        ]);

        return ['token_de_verificacion' => $token, 'token_vence_en' => $vence];
    }
}
