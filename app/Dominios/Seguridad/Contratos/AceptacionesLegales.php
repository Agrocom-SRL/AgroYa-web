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
}
