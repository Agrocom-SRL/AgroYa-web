<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Versiones vigentes de los documentos legales (`docs/politicas/legal.md`). Hasta el 2026-12-22 este contrato también
 * exigía y guardaba la aceptación de cada cuenta de app (`sec_aceptaciones`, ADR 0046 punto 31): se retiró por decisión
 * del dueño ese día — «nadie que no acepte se va a registrar; no deberíamos ni guardar ese check, y peor aún mostrarlo
 * en el panel» — así que los métodos de exigir/registrar/leer una aceptación ya no existen. El editor versionado de los
 * documentos (`/terminos`, `/privacidad`, `LegalController`) sigue vigente: solo se retiró la aceptación por cuenta.
 */
interface AceptacionesLegales
{
    /** Las versiones vigentes, sus fechas, las direcciones de las páginas y la edad mínima. */
    public function vigentes(): VersionesLegales;
}
