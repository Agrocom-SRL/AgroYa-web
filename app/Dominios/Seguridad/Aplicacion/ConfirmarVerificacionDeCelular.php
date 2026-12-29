<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Confirma el código de 6 dígitos enviado por correo (ADR 0089) y entrega el token de verificación. El celular
 * ya no se verifica: queda como dato de contacto, y el código de acceso va siempre por correo, nunca por SMS.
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

    public function __construct(
        private readonly CodigosDeVerificacion $codigos,
        private readonly CuentasDeRevision $revision,
    ) {}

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

            $acierta = hash_equals($registro->codigo_hash, CodigosDeVerificacion::hashDeCelular((string) $registro->app, (string) ($registro->telefono ?? $registro->correo), $codigo))
                || ($this->codigos->modoDeDesarrollo() && hash_equals(CodigosDeVerificacion::CODIGO_DE_DESARROLLO, trim($codigo)));

            if (! $acierta) {
                $registro->save();

                return null;
            }

            // Un ingreso con el código fijo de una cuenta de revisión queda en la bitácora (ADR 0097).
            if ($registro->correo !== null) {
                $fijo = $this->revision->codigoPara((string) $registro->correo, (string) $registro->app);

                if ($fijo !== null && hash_equals($fijo, trim($codigo))) {
                    $this->revision->registrarIngreso((string) $registro->correo, (string) $registro->app);
                }
            }

            $token = Str::random(40);
            $registro->verificada_en = now();
            $registro->token_hash = TokensDeVerificacionDeTelefono::hash($token);
            $registro->token_vence_en = now()->addMinutes((int) config('verificacion.celular.token_vigencia_minutos', 30));
            $registro->token_entregado_en = now();
            $registro->save();

            return ['token_de_verificacion' => $token, 'token_vence_en' => $registro->token_vence_en, 'app' => $registro->app];
        });

        return $resultado ?? throw new CodigoInvalido;
    }
}
