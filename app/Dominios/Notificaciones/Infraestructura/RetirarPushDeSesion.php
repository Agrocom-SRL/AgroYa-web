<?php

namespace App\Dominios\Notificaciones\Infraestructura;

use App\Dominios\Notificaciones\Aplicacion\DispositivosPush;
use App\Dominios\Seguridad\Contratos\Eventos\SesionDeDispositivoRevocada;

/** Borra el token de push ligado a una sesión revocada (cierre de sesión, panel, cambio de contraseña, eliminación). */
final class RetirarPushDeSesion
{
    public function __construct(private readonly DispositivosPush $push) {}

    public function handle(SesionDeDispositivoRevocada $evento): void
    {
        $this->push->retirarDeSesion($evento->tokenDispositivoId);
    }
}
