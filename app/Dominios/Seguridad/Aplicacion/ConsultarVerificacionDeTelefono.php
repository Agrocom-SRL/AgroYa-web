<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * El sondeo de la app (ADR 0071): `pendiente`, `verificada` o `vencida`. Al verificarse el registro, entrega el token de
 * verificación UNA sola vez (se guarda su hash; no se puede volver a leer): si la respuesta se pierde, la persona vuelve a
 * verificar. Si la verificación es de una cuenta que ya existe no hay token: el webhook marcó su teléfono.
 */
final class ConsultarVerificacionDeTelefono
{
    /**
     * @param  int|null  $usuarioId  La cuenta que consulta (verificación de la cuenta existente), o `null` en el registro.
     * @return array{estado: string, token_de_verificacion: ?string, token_vence_en: ?CarbonInterface}|null `null` si no existe.
     */
    public function ejecutar(string $verificacionId, ?int $usuarioId = null): ?array
    {
        $registro = SecVerificacionDeTelefono::query()
            ->where('uuid', $verificacionId)
            ->where('usuario_id', $usuarioId)
            ->first();

        if ($registro === null) {
            return null;
        }

        if ($registro->verificada_en === null) {
            return ['estado' => $registro->vence_en->isPast() ? 'vencida' : 'pendiente', 'token_de_verificacion' => null, 'token_vence_en' => null];
        }

        // De la cuenta existente: ya quedó marcada por el webhook.
        if ($usuarioId !== null) {
            return ['estado' => 'verificada', 'token_de_verificacion' => null, 'token_vence_en' => null];
        }

        if ($registro->token_entregado_en === null) {
            $token = $this->entregarToken($registro);

            if ($token !== null) {
                return ['estado' => 'verificada', 'token_de_verificacion' => $token, 'token_vence_en' => $registro->token_vence_en];
            }
        }

        $vigente = $registro->token_usado_en !== null || ($registro->token_vence_en !== null && $registro->token_vence_en->isFuture());

        return ['estado' => $vigente ? 'verificada' : 'vencida', 'token_de_verificacion' => null, 'token_vence_en' => null];
    }

    /** Entrega el token a una sola consulta: el que gana la actualización condicionada es el único que lo ve. */
    private function entregarToken(SecVerificacionDeTelefono $registro): ?string
    {
        $token = Str::random(40);
        $vence = now()->addMinutes((int) config('verificacion.whatsapp.token_vigencia_minutos', 30));

        $filas = SecVerificacionDeTelefono::query()
            ->whereKey($registro->id)
            ->whereNull('token_entregado_en')
            ->update([
                'token_hash' => TokensDeVerificacionDeTelefono::hash($token),
                'token_vence_en' => $vence,
                'token_entregado_en' => now(),
            ]);

        if ($filas === 0) {
            return null;
        }

        $registro->token_vence_en = $vence;

        return $token;
    }
}
