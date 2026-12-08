<?php

use App\Dominios\Negociacion\Aplicacion\AutorizarCanalEnVivo;
use Illuminate\Support\Facades\Broadcast;

/*
 * Canales privados del socket (Reverb). Sin lógica acá: la regla vive en `AutorizarCanalEnVivo`.
 * Se firman por `POST /api/broadcasting/auth` con el token del dispositivo.
 */

Broadcast::channel('usuario.{id}', fn ($usuario, string $id) => ctype_digit($id) && app(AutorizarCanalEnVivo::class)->usuario((int) $usuario->id, (int) $id));

Broadcast::channel('solicitud.{id}', fn ($usuario, string $id) => ctype_digit($id) && app(AutorizarCanalEnVivo::class)->solicitud((int) $usuario->id, (int) $id));

Broadcast::channel('conversacion.{solicitudId}.{proveedorId}', fn ($usuario, string $solicitudId, string $proveedorId) => ctype_digit($solicitudId) && ctype_digit($proveedorId)
    && app(AutorizarCanalEnVivo::class)->conversacion((int) $usuario->id, (int) $solicitudId, (int) $proveedorId));
