<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Aceptación de los documentos legales y declaración de mayoría de edad de una cuenta de app (ADR 0046, punto 31;
 * `docs/politicas/legal.md`). Las versiones vigentes salen de `config/legal.php`; la constancia vive en
 * `sec_aceptaciones` (solo se inserta) y la de la mayoría de edad en `sec_usuarios.mayoria_declarada_en`. Los registros de
 * `Solicitudes` y `Proveedores` la piden por este contrato y nunca tocan esas tablas.
 */
interface AceptacionesLegales
{
    /** Las versiones vigentes, sus fechas, las direcciones de las páginas y la edad mínima. */
    public function vigentes(): VersionesLegales;

    /**
     * Exige que las versiones que la app mostró sean las vigentes.
     *
     * @throws VersionLegalDesactualizada si alguna no lo es.
     */
    public function exigirVigentes(ConstanciaDeRegistro $constancia): void;

    /**
     * Guarda la constancia de una cuenta recién creada: una fila por documento aceptado y la fecha de la declaración
     * de mayoría de edad. Va dentro de la transacción del registro: si falla, no queda la cuenta.
     */
    public function registrarAlCrearCuenta(int $usuarioId, ConstanciaDeRegistro $constancia): void;

    /**
     * Lo que la cuenta todavía no aceptó de las versiones vigentes (ADR 0077): solo los documentos pendientes, con su
     * versión y su dirección. `null` si está al día. Una cuenta sin ninguna aceptación (altas de la oficina, operadores de
     * una empresa) los tiene pendientes a los dos.
     *
     * @return array{terminos?: array{version: string, url: string}, privacidad?: array{version: string, url: string}}|null
     */
    public function pendientesDe(int $usuarioId): ?array;

    /**
     * Guarda la aceptación de la cuenta con sesión: una fila por documento pendiente (una cuenta al día no inserta nada).
     *
     * @throws VersionLegalDesactualizada si alguna versión enviada no es la vigente (`terminos_version`, `privacidad_version`).
     */
    public function aceptarVigentes(int $usuarioId, string $terminosVersion, string $privacidadVersion, TipoCuenta $app, ?string $uuidDispositivo): void;
}
