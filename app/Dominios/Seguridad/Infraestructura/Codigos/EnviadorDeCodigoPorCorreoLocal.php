<?php

namespace App\Dominios\Seguridad\Infraestructura\Codigos;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use Illuminate\Support\Facades\Mail;

/**
 * Canal de desarrollo: en APP_ENV `local`, con `VERIFICACION_CODIGO_POR_CORREO_LOCAL` y sin WhatsApp (o SMS) configurado,
 * el código sale por correo a una dirección fija que atrapa Mailpit. En cualquier otro entorno se comporta igual que el
 * enviador que envuelve, aunque la variable esté en verdadero. Con el canal configurado, siempre usa el canal real.
 */
final class EnviadorDeCodigoPorCorreoLocal implements EnviadorDeCodigo
{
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

        Mail::to((string) config('verificacion.correo_local.destinatario', 'codigos@agroya.local'))
            ->send(new CorreoDeCodigoLocal($destino->valor, $codigo, $destino->canal->value));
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
