<?php

namespace App\Dominios\Seguridad\Contratos;

/** Foto de una cuenta para mostrar en el panel (ver {@see LecturaCuentas}). */
final readonly class DatosCuenta
{
    public function __construct(
        public int $id,
        public string $nombre,
        /** Nulo en una cuenta de app registrada por celular (ADR 0082). */
        public ?string $username,
        public ?string $email,
        public bool $activa,
        public TipoCuenta $tipoCuenta = TipoCuenta::Panel,
        /** `sec_personas.id`: la persona única de la cuenta de app; nulo si no se registró con documento. */
        public ?int $personaId = null,
        public ?string $telefono = null,
    ) {}
}
