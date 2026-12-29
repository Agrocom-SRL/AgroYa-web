<?php

namespace App\Dominios\Notificaciones\Contratos;

/** ¿Hay alguien que reciba los correos de avisos al administrador (ADR 0110)? Lo muestra Configuración › Correo. */
interface LecturaDestinatariosDeAvisosPorCorreo
{
    /** Falso solo si los avisos están activados y no hay a quién escribir. */
    public function alguienLosRecibe(): bool;
}
