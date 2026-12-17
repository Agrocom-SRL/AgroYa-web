<?php

namespace App\Dominios\Seguridad\Dominio;

/** Estado de una solicitud de cambio de datos personales (ADR 0088). */
enum EstadoDeSolicitudDeCambio: string
{
    /** Pedida por la persona, a la espera de un administrador. Hay a lo sumo una por cuenta. */
    case Pendiente = 'pendiente';

    /** Un administrador la aprobó: los datos propuestos ya se aplicaron. */
    case Aprobada = 'aprobada';

    /** Un administrador la rechazó con un motivo que la persona ve. */
    case Rechazada = 'rechazada';

    /**
     * Tabla de transiciones permitidas (invariante 7 de CLAUDE.md): solo la pendiente se resuelve, una vez. Aprobada y
     * rechazada son terminales; otro cambio es otra solicitud.
     *
     * @return list<self>
     */
    public function siguientes(): array
    {
        return match ($this) {
            self::Pendiente => [self::Aprobada, self::Rechazada],
            self::Aprobada, self::Rechazada => [],
        };
    }

    public function puedePasarA(self $destino): bool
    {
        return in_array($destino, $this->siguientes(), true);
    }
}
