<?php

namespace App\Dominios\Compartido\Dominio;

/**
 * Lo que «Aprobar todo» haría con una cuenta (ADR 0103), para que el administrador lo vea antes de confirmar. Los tres
 * listados son textos listos para mostrar.
 */
final readonly class ResumenDeAprobacionTotal
{
    /**
     * @param  bool  $disponible  Si queda algo por aprobar y la cuenta lo admite (ni suspendida ni dada de baja).
     * @param  list<string>  $porAprobar  Lo que queda aprobado al confirmar, también lo que estaba rechazado (y lo dice).
     * @param  list<string>  $faltan  Documentos y fotos que faltan: solo informa, se aprueba igual.
     * @param  list<string>  $noSeTocan  Lo suspendido, que sigue como está.
     */
    public function __construct(
        public bool $disponible,
        public array $porAprobar = [],
        public array $faltan = [],
        public array $noSeTocan = [],
    ) {}

    /** Identifica lo que se mostró: si al confirmar ya es otra cosa, no se aprueba algo que el administrador no vio. */
    public function huella(): string
    {
        return sha1((string) json_encode([$this->porAprobar, $this->faltan, $this->noSeTocan]));
    }
}
