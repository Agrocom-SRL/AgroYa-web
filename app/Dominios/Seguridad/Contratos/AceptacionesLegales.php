<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Versiones vigentes de los documentos legales y aceptación única por cuenta de app (ADR 0108, `docs/politicas/legal.md`).
 * Cada cuenta acepta los términos y la privacidad UNA sola vez: quien se registra en la app, en ese paso; la cuenta que
 * creó otra persona (la oficina, o el encargado de una empresa), en su primer ingreso. Después no se vuelve a pedir,
 * aunque los documentos cambien.
 */
interface AceptacionesLegales
{
    /** Las versiones vigentes, sus fechas, las direcciones de las páginas y la edad mínima. */
    public function vigentes(): VersionesLegales;

    /**
     * Guarda la aceptación de quien se registra en la app (casilla del registro). Una versión que la app no envió se
     * anota con la vigente. Nunca rechaza el registro.
     */
    public function registrarAlCrearCuenta(int $usuarioId, TipoCuenta $app, ?string $terminosVersion, ?string $privacidadVersion): void;

    /**
     * Los documentos que la cuenta debe aceptar en su primer ingreso, o `null` si no debe nada: la cuenta se registró
     * sola en la app o ya aceptó alguna vez, sea cual sea la versión.
     *
     * @return array{terminos: array{version: string, url: string}, privacidad: array{version: string, url: string}}|null
     */
    public function pendientesDe(int $usuarioId): ?array;

    /**
     * Acepta las versiones que la app mostró. Si la cuenta no debe nada, no hace nada: repetirlo es inofensivo.
     *
     * @throws VersionLegalDesactualizada si falta una versión o ya no es la vigente: la persona leyó un texto viejo.
     */
    public function aceptar(int $usuarioId, TipoCuenta $app, ?string $terminosVersion, ?string $privacidadVersion): void;
}
