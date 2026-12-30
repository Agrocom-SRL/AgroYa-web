<?php

namespace App\Dominios\Soporte\Contratos;

/** Lo que otro módulo puede saber de un ticket del formulario público (ADR 0112): solo el nombre que se escribió. */
interface LecturaTicketsDeLaWeb
{
    /** @return string|null `null` si el ticket no es de la web; `''` si sus datos ya se borraron. */
    public function nombre(int $ticketId): ?string;
}
