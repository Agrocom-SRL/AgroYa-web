<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use InvalidArgumentException;

/**
 * Los avisos de la cuenta que no nacen de una solicitud (ADR 0066): ponerla o sacarla de «en espera» y el recordatorio de documentos
 * pendientes. El evento ya trae el tipo, la clave idempotente, los parámetros del texto y el recurso (`cliente`, `operador` o `proveedor`)
 * al que lleva el aviso; solo le importa a la cuenta del sujeto.
 */
final class ReglaAvisoDeSujeto implements ReglaNotificacion
{
    public function evento(): string
    {
        return AvisoDeSujeto::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof AvisoDeSujeto) {
            throw new InvalidArgumentException('ReglaAvisoDeSujeto solo atiende AvisoDeSujeto.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::from($evento->tipo),
            claveEvento: $evento->claveEvento,
            parametros: $evento->parametros,
            recurso: RecursoNotificable::from($evento->sujetoTipo),
            recursoId: $evento->sujetoId,
            destinatarios: array_map(static fn (int $usuarioId): Destinatario => Destinatario::usuario($usuarioId), array_values(array_unique($evento->usuarios))),
        );
    }
}
