<?php

namespace App\Dominios\Soporte\Aplicacion;

/** Los parámetros de la política de soporte (ADR 0057), leídos de `config/soporte.php` cada vez que se piden. */
final class ParametrosDeSoporte
{
    public function asuntoMax(): int
    {
        return max(1, (int) config('soporte.asunto_max', 120));
    }

    public function textoMin(): int
    {
        return max(1, (int) config('soporte.texto_min', 10));
    }

    public function textoMax(): int
    {
        return max($this->textoMin(), (int) config('soporte.texto_max', 2000));
    }

    public function abiertosMax(): int
    {
        return max(1, (int) config('soporte.abiertos_max', 5));
    }

    public function reabrirDias(): int
    {
        return max(1, (int) config('soporte.reabrir_dias', 14));
    }

    public function autocierreDias(): int
    {
        return max(1, (int) config('soporte.autocierre_dias', 7));
    }

    public function enviosPorHora(): int
    {
        return max(1, (int) config('soporte.envios_por_hora', 10));
    }

    public function webPorHora(): int
    {
        return max(1, (int) config('soporte.web_por_hora', 30));
    }

    public function webPorDia(): int
    {
        return max(1, (int) config('soporte.web_por_dia', 150));
    }

    public function webBorrarDatosMeses(): int
    {
        return max(1, (int) config('soporte.web_borrar_datos_meses', 12));
    }
}
