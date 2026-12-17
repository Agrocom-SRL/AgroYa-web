<?php

namespace App\Dominios\Seguridad\Contratos;

use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;

/**
 * Envía un código de un solo uso por un canal (ADR 0046, punto 29, y ADR 0086). El dominio solo conoce esta interfaz: el
 * correo sale por `Notification` con el SMTP del panel, y el SMS por el adaptador que se enchufa en
 * `config/verificacion.php` (`canales.sms.adaptador`); sin uso: el SMS se retiró y el código va solo por correo (ADR 0089).
 */
interface EnviadorDeCodigo
{
    /** Si el canal puede enviar ahora (el adaptador existe y el correo está configurado). */
    public function disponible(CanalDeCodigo $canal): bool;

    /**
     * @throws CanalNoDisponible si el canal no puede enviar.
     */
    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void;
}
