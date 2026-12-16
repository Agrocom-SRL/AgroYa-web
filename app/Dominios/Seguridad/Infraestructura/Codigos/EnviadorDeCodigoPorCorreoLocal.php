<?php

namespace App\Dominios\Seguridad\Infraestructura\Codigos;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Canal de desarrollo: en APP_ENV `local`, con `VERIFICACION_CODIGO_POR_CORREO_LOCAL` y sin SMS configurado,
 * el código sale por correo a una dirección fija que atrapa Mailpit. En cualquier otro entorno se comporta igual que el
 * enviador que envuelve, aunque la variable esté en verdadero. Con el canal configurado, siempre usa el canal real.
 *
 * Sale siempre por el mailer `codigo_local` (Mailpit, sin cifrado ni usuario): el SMTP real que el panel carga en
 * `plt_configuraciones` reescribe solo el mailer `smtp` y no lo alcanza. Si Mailpit no responde, registra un aviso sin el
 * código y el canal cuenta como no disponible (503 `canal_no_disponible`), nunca un 500.
 */
final class EnviadorDeCodigoPorCorreoLocal implements EnviadorDeCodigo
{
    public const MAILER = 'codigo_local';

    public function __construct(private readonly EnviadorDeCodigo $real) {}

    public function disponible(CanalDeCodigo $canal): bool
    {
        return $this->real->disponible($canal) || $this->reemplaza($canal);
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        if ($this->real->disponible($destino->canal) || ! $this->reemplaza($destino->canal)) {
            $this->real->enviar($destino, $codigo, $proposito);

            return;
        }

        try {
            Mail::mailer(self::MAILER)
                ->to((string) config('verificacion.correo_local.destinatario', 'codigos@agroya.local'))
                ->send(new CorreoDeCodigoLocal(
                    $destino->valor,
                    $codigo,
                    $destino->canal->value,
                    $proposito,
                    (int) config('verificacion.celular.vigencia_minutos', 10),
                ));
        } catch (Throwable $falla) {
            // Sin el código ni el teléfono: solo el motivo, para saber que Mailpit está apagado.
            Log::warning('No se pudo enviar el código de desarrollo a Mailpit.', [
                'mailer' => self::MAILER,
                'canal' => $destino->canal->value,
                'error' => $falla::class,
            ]);

            throw new CanalNoDisponible($destino->canal);
        }
    }

    public static function activo(): bool
    {
        return app()->environment('local') && (bool) config('verificacion.correo_local.activo', false);
    }

    private function reemplaza(CanalDeCodigo $canal): bool
    {
        return $canal !== CanalDeCodigo::Correo && self::activo();
    }
}
