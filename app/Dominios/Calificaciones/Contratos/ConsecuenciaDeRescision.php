<?php

namespace App\Dominios\Calificaciones\Contratos;

/**
 * La consecuencia exacta de rescindir con una causa, calculada por el servidor (ADR 0058, punto 8). Es lo que
 * `GET /solicitudes/{id}/rescision/consecuencia` muestra antes de confirmar; `version` cambia si cambia cualquier cifra.
 */
final readonly class ConsecuenciaDeRescision
{
    public function __construct(
        public string $tramo,
        public int $peso,
        /** Puntos de reincidencia que sumaría si la penalización queda firme. */
        public int $puntos,
        public string $causa,
        /** `firme` o `provisional` (cuenta en el promedio, no en los puntos, hasta que un administrador decida). */
        public string $estado,
        public string $promedioActual,
        public string $promedioResultante,
        public int $puntos90dActual,
        public int $puntos90dResultante,
        public string $nivelActual,
        public string $nivelResultante,
        /** El sistema propondría una suspensión (o revisión) a un administrador. */
        public bool $proponeSuspension,
        public int $horasParaEvidencia,
    ) {}

    public function version(): string
    {
        return substr(hash('sha256', json_encode($this->aArreglo(false), JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** @return array<string, mixed> */
    public function aArreglo(bool $conVersion = true): array
    {
        $datos = [
            'tramo' => $this->tramo,
            'peso' => $this->peso,
            'puntos' => $this->puntos,
            'causa' => $this->causa,
            'estado' => $this->estado,
            'promedio_actual' => $this->promedioActual,
            'promedio_resultante' => $this->promedioResultante,
            'puntos_90d_actual' => $this->puntos90dActual,
            'puntos_90d_resultante' => $this->puntos90dResultante,
            'nivel_actual' => $this->nivelActual,
            'nivel_resultante' => $this->nivelResultante,
            'propone_suspension' => $this->proponeSuspension,
            'horas_para_evidencia' => $this->horasParaEvidencia,
        ];

        return $conVersion ? [...$datos, 'version_consecuencia' => $this->version()] : $datos;
    }
}
