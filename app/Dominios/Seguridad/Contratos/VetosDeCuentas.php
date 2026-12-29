<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Veto de una cuenta de las apps (ADR 0116): sus identificadores no pueden volver a registrarse durante 5 años.
 * Solo se guarda su HMAC con la clave de la aplicación.
 */
interface VetosDeCuentas
{
    public function vetar(int $usuarioId, string $motivo, int $actorUsuarioId): void;

    public function quitar(int $usuarioId, string $motivo, int $actorUsuarioId): void;

    public function renovar(int $usuarioId, string $motivo, int $actorUsuarioId): void;

    /** @return array{motivo: string, vetada_en: \DateTimeInterface, vence_en: \DateTimeInterface}|null */
    public function vigente(int $usuarioId): ?array;

    public function estaVetado(?string $telefono, ?string $correo, ?string $documentoTipo, ?string $documentoNumero): bool;

    /** La cuenta de la otra app de la misma persona, si existe y no está vetada. */
    public function otraCuenta(int $usuarioId): ?int;

    /**
     * Los vetos vigentes, sin datos personales: cuenta (número), motivo, quién y fechas.
     *
     * @return LengthAwarePaginator<int, \stdClass>
     */
    public function vigentes(int $porPagina = 20, ?string $tipoCuenta = null): LengthAwarePaginator;

    /** @return array<string, int> vetos vigentes por `tipo_cuenta`: la misma fuente que la lista. */
    public function vigentesPorTipoDeCuenta(): array;

    /** Borra las huellas de los vetos cumplidos. @return int cuántos vetos terminaron. */
    public function purgar(): int;

    /** @throws RegistroNoDisponible si alguno de los datos es de una cuenta vetada. */
    public function exigirLibre(?string $telefono, ?string $correo, ?string $documentoTipo, ?string $documentoNumero): void;
}
