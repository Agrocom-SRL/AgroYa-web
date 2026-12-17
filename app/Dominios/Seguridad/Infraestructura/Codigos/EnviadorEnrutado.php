<?php

namespace App\Dominios\Seguridad\Infraestructura\Codigos;

use App\Dominios\Compartido\Aplicacion\ConfiguracionDeCorreo;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CodigoDeVerificacion;
use Illuminate\Support\Facades\Notification;

/**
 * El {@see EnviadorDeCodigo} de la aplicación (ADR 0046, punto 29): el código sale solo por correo (ADR 0089), con una
 * `Notification` y el mailer configurado en el panel. Sin SMTP el canal no está disponible (`503 canal_no_disponible`).
 */
final class EnviadorEnrutado implements EnviadorDeCodigo
{
    public function __construct(private readonly ConfiguracionDeCorreo $correo) {}

    public function disponible(CanalDeCodigo $canal): bool
    {
        return $this->correo->estaConfigurado();
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        if ($this->enModoDeDesarrollo() && config('mail.default') === 'array') {
            return;
        }

        Notification::route('mail', $destino->valor)->notify(
            new CodigoDeVerificacion($destino->nombre, $codigo, $proposito, (int) config('verificacion.codigo.vigencia_minutos', 10)),
        );
    }

    private function enModoDeDesarrollo(): bool
    {
        return (bool) config('verificacion.modo_desarrollo') && in_array(config('app.env'), ['local', 'testing'], true);
    }
}
