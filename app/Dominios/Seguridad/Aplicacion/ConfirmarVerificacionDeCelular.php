<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Confirma el código de 6 dígitos que llegó al celular por WhatsApp (ADR 0082) y entrega el token de verificación.
 *
 * Un solo uso, 5 intentos por verificación, vigente según `vence_en` (10 minutos desde el envío). Cualquier fallo (id
 * inexistente, código errado, vencida, gastada o sin intentos) lanza la misma {@see CodigoInvalido}: no se distingue el
 * motivo hacia fuera. El código y el token no se escriben en logs ni en mensajes. El token (40 caracteres, un solo uso,
 * 30 minutos) se guarda solo con hash y queda atado al teléfono y a la app de la verificación; se canjea con
 * {@see TokensDeVerificacionDeTelefono::canjear()}.
 */
final class ConfirmarVerificacionDeCelular
{
    public const INTENTOS_MAXIMOS = 5;

    public function __construct(private readonly CodigosDeVerificacion $codigos) {}

    /**
     * HMAC del código atado a la app y al teléfono. Debe ser IDÉNTICO a `IniciarVerificacionDeCelular::hash` (A4); A7 las
     * unifica en una sola.
     */
    public static function hashDelCodigo(string $app, string $telefonoE164, string $codigo): string
    {
        return hash_hmac('sha256', 'celular|'.$app.'|'.$telefonoE164.'|'.trim($codigo), (string) config('app.key'));
    }

    /**
     * @return array{token_de_verificacion: string, token_vence_en: CarbonInterface, app: string}
     *
     * @throws CodigoInvalido
     */
    public function ejecutar(string $verificacionId, string $codigo): array
    {
        $resultado = DB::transaction(function () use ($verificacionId, $codigo): ?array {
            $registro = SecVerificacionDeTelefono::query()
                ->where('uuid', $verificacionId)
                ->whereNotNull('app')
                ->whereNull('verificada_en')
                ->where('vence_en', '>', now())
                ->lockForUpdate()
                ->first();

            if ($registro === null || $registro->intentos >= self::INTENTOS_MAXIMOS) {
                return null;
            }

            $registro->intentos++;

            $acierta = hash_equals($registro->codigo_hash, self::hashDelCodigo((string) $registro->app, (string) $registro->telefono, $codigo))
                || ($this->codigos->modoDeDesarrollo() && hash_equals(CodigosDeVerificacion::CODIGO_DE_DESARROLLO, trim($codigo)));

            if (! $acierta) {
                $registro->save();

                return null;
            }

            $token = Str::random(40);
            $registro->verificada_en = now();
            $registro->token_hash = TokensDeVerificacionDeTelefono::hash($token);
            $registro->token_vence_en = now()->addMinutes((int) config('verificacion.whatsapp.token_vigencia_minutos', 30));
            $registro->token_entregado_en = now();
            $registro->save();

            return ['token_de_verificacion' => $token, 'token_vence_en' => $registro->token_vence_en, 'app' => $registro->app];
        });

        return $resultado ?? throw new CodigoInvalido;
    }
}
