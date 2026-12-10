<?php

namespace App\Dominios\Seguridad\Infraestructura\Whatsapp;

/** Responde a la persona por WhatsApp con un mensaje de texto libre de servicio (gratis dentro de las 24 h de su mensaje). */
interface RespondedorDeWhatsapp
{
    /** @param  string  $destino  Teléfono tal como lo entregó Meta (`from`, sin `+`). */
    public function responder(string $destino, string $texto): void;
}
