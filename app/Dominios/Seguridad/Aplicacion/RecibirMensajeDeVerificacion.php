<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Procesa un mensaje entrante del webhook de WhatsApp (ADR 0071). Busca la verificación vigente por el hash del código y
 * solo la da por buena si el remitente es el número declarado: WhatsApp autentica al remitente, así que quien no tiene el
 * teléfono no puede verificarlo aunque conozca el código. Es idempotente por id de mensaje (Meta reintenta), y limita los
 * mensajes por remitente para que no sirva de relevo de respuestas. No guarda ni registra el texto de nadie.
 */
final class RecibirMensajeDeVerificacion
{
    /** @param  string  $remitente  Teléfono tal como lo entrega Meta (`from`: dígitos con el país, sin `+`). */
    public function ejecutar(string $mensajeId, string $remitente, ?string $codigo): ResultadoDeMensajeDeVerificacion
    {
        $codigo = $codigo === null ? '' : trim($codigo);

        if ($codigo === '' || preg_match('/^\d{6}$/', $codigo) !== 1) {
            return ResultadoDeMensajeDeVerificacion::Ignorado;
        }

        // Meta reintenta el mismo mensaje: se atiende una sola vez.
        if (! Cache::add('whatsapp-inverso|mensaje|'.sha1($mensajeId), 1, now()->addDays(2))) {
            return ResultadoDeMensajeDeVerificacion::Ignorado;
        }

        $clave = 'whatsapp-inverso|remitente|'.sha1($remitente);

        if (RateLimiter::tooManyAttempts($clave, (int) config('verificacion.whatsapp.mensajes_por_remitente_hora', 10))) {
            return ResultadoDeMensajeDeVerificacion::Ignorado;
        }

        RateLimiter::hit($clave, 3600);

        $telefono = NumeroDeTelefono::normalizar('+'.ltrim($remitente, '+'));

        return DB::transaction(function () use ($codigo, $telefono): ResultadoDeMensajeDeVerificacion {
            $candidatas = SecVerificacionDeTelefono::query()
                ->where('codigo_hash', IniciarVerificacionDeTelefono::hash($codigo))
                ->whereNull('verificada_en')
                ->where('created_at', '>', now()->subDay())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            if ($candidatas->isEmpty()) {
                return ResultadoDeMensajeDeVerificacion::Vencida;
            }

            $vigentes = $candidatas->filter(fn (SecVerificacionDeTelefono $v): bool => $v->vence_en->isFuture());

            if ($vigentes->isEmpty()) {
                return ResultadoDeMensajeDeVerificacion::Vencida;
            }

            $propia = $telefono === null ? null : $vigentes->first(fn (SecVerificacionDeTelefono $v): bool => $v->telefono === $telefono);

            if ($propia === null) {
                return ResultadoDeMensajeDeVerificacion::OtroNumero;
            }

            $propia->verificada_en = now();
            $propia->save();

            if ($propia->usuario_id !== null) {
                $this->marcarCuenta($propia);
            }

            return ResultadoDeMensajeDeVerificacion::Verificada;
        });
    }

    /** La cuenta que verificaba su teléfono, si todavía tiene ese mismo número. */
    private function marcarCuenta(SecVerificacionDeTelefono $verificacion): void
    {
        $usuario = SecUser::query()->find($verificacion->usuario_id);

        if ($usuario !== null && $usuario->telefono === $verificacion->telefono) {
            (new MarcarCanalVerificado)->ejecutar($usuario, CanalDeCodigo::Whatsapp);
        }
    }
}
