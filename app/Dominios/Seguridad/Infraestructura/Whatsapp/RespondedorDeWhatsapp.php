<?php

namespace App\Dominios\Seguridad\Infraestructura\Whatsapp;

/**
 * Responde a la persona por WhatsApp con un mensaje de texto libre de servicio (dentro de las 24 h de su mensaje).
 * Desde el 1/10/2026 Meta cobra cada mensaje de servicio por encima de 1.000 al mes y por número (ADR 0071, enmienda
 * de costos). La respuesta es opcional: la verificación no depende de ella.
 */
interface RespondedorDeWhatsapp
{
    /** @param  string  $destino  Teléfono tal como lo entregó Meta (`from`, sin `+`). */
    public function responder(string $destino, string $texto): void;
}
