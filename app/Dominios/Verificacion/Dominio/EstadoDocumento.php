<?php

namespace App\Dominios\Verificacion\Dominio;

/**
 * Estado de un documento (especificación §4.3): `en_revision` hasta que un
 * administrador lo aprueba o rechaza; `vencido` lo marca el proceso diario.
 *
 * Versiones (ADR 0073): cada archivo subido es una versión. `en_revision` es la «pendiente de verificación»;
 * `aprobado` es la vigente; `anulado` es la que su dueño retiró antes de que se revisara (o la reemplazada por otra
 * sin revisar); `archivado` es la vigente que una versión nueva aprobada reemplazó. Los dos últimos son historia.
 */
enum EstadoDocumento: string
{
    case EnRevision = 'en_revision';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
    case Vencido = 'vencido';
    case Anulado = 'anulado';
    case Archivado = 'archivado';

    /** Nombre de la versión en el contrato de versiones (ADR 0073); `en_revision` es `pendiente_verificacion`. */
    public function version(): string
    {
        return match ($this) {
            self::EnRevision => 'pendiente_verificacion',
            default => $this->value,
        };
    }

    /** Si es historia: ya no se muestra como vigente ni espera nada. */
    public function esHistoria(): bool
    {
        return in_array($this, [self::Anulado, self::Archivado], true);
    }

    public function tono(): string
    {
        return match ($this) {
            self::EnRevision => 'warning',
            self::Aprobado => 'success',
            self::Rechazado => 'danger',
            self::Vencido => 'danger',
            self::Anulado, self::Archivado => 'secondary',
        };
    }
}
