<?php

namespace App\Dominios\Flota\Contratos;

/** Un dron de la cuenta, para explicar su estado en la app y en el panel (ADR 0103). */
final readonly class DatosDronDeCuenta
{
    /**
     * @param  int  $fotos  Fotos que valen: aprobadas o en revisión, sin las rechazadas.
     */
    public function __construct(
        public int $id,
        public string $nombre,
        public string $estado,
        public int $fotos,
        public int $fotosEnRevision,
        public int $fotosRechazadas = 0,
    ) {}

    /** Solo un aviso: que falten fotos no impide ofertar con un dron aprobado. */
    public function faltanFotos(): bool
    {
        return $this->fotos === 0;
    }
}
