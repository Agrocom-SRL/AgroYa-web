<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\NivelDeReincidencia;

/** Los umbrales de la rescisión escalonada (ADR 0058), leídos de `config/penalizaciones.php` en cada uso. */
final class ParametrosDePenalizacion
{
    public function graciaHoras(): int
    {
        return max(0, (int) config('penalizaciones.gracia_horas', 2));
    }

    public function cercanaHoras(): int
    {
        return max(0, (int) config('penalizaciones.cercana_horas', 72));
    }

    public function evidenciaHoras(): int
    {
        return max(1, (int) config('penalizaciones.evidencia_horas', 72));
    }

    public function apelacionDias(): int
    {
        return max(1, (int) config('penalizaciones.apelacion_dias', 7));
    }

    public function ventanaReincidenciaDias(): int
    {
        return max(1, (int) config('penalizaciones.reincidencia.dias', 90));
    }

    public function suspensionDias(): int
    {
        return max(1, (int) config('penalizaciones.reincidencia.suspension_dias', 14));
    }

    public function segundaSuspensionDias(): int
    {
        return max(1, (int) config('penalizaciones.reincidencia.segunda_suspension_dias', 180));
    }

    public function ventanaCumplimiento(): int
    {
        return max(1, (int) config('penalizaciones.cumplimiento.ventana_trabajos', 20));
    }

    public function minimoCumplimiento(): int
    {
        return max(1, (int) config('penalizaciones.cumplimiento.minimo_trabajos', 5));
    }

    /** @return array{aviso: int, prioridad_baja: int, suspension: int, revision: int} */
    public function cortes(): array
    {
        return [
            'aviso' => (int) config('penalizaciones.reincidencia.aviso', 1),
            'prioridad_baja' => (int) config('penalizaciones.reincidencia.prioridad_baja', 3),
            'suspension' => (int) config('penalizaciones.reincidencia.suspension', 6),
            'revision' => (int) config('penalizaciones.reincidencia.revision', 9),
        ];
    }

    public function nivelDe(int $puntos): NivelDeReincidencia
    {
        return NivelDeReincidencia::deLosPuntos($puntos, $this->cortes());
    }
}
