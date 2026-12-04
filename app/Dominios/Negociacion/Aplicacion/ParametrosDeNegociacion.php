<?php

namespace App\Dominios\Negociacion\Aplicacion;

/** Parámetros de la negociación (`config/negociacion.php`, `config/medios.php`; ADR 0016). Nada de esto es un secreto. */
final class ParametrosDeNegociacion
{
    public function vigenciaOfertaHoras(): int
    {
        return max(1, (int) config('negociacion.vigencia_oferta_horas', 24));
    }

    public function calificacionesMinimasParaContar(): int
    {
        return max(0, (int) config('negociacion.oleadas.calificaciones_minimas_para_contar', 3));
    }

    public function maxOfertas(): int
    {
        return max(1, (int) config('negociacion.max_ofertas_por_negociacion', 5));
    }

    public function precioMaximo(): string
    {
        return (string) config('negociacion.precio_ha_maximo', '10000.0000');
    }

    public function ventanaCancelacionDias(): int
    {
        return max(1, (int) config('negociacion.ventana_cancelacion_dias', 90));
    }

    public function umbralCancelacion(): string
    {
        return (string) config('negociacion.umbral_cancelacion_alerta', '0.30');
    }

    public function plazoCalificacionDias(): int
    {
        return max(1, (int) config('negociacion.plazo_calificacion_dias', 7));
    }

    /** Peso máximo de una foto del chat, en KB: la app la comprime antes de subirla. */
    public function fotoMaxKb(): int
    {
        return max(1, (int) config('medios.peso_maximo_kb', 300));
    }
}
