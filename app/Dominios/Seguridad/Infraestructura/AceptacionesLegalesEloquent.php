<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\VersionesLegales;

/**
 * Versiones vigentes desde el módulo `Legal` (`leg_documentos`/`leg_versiones`, ADR 0099 punto 7 — antes vivían en
 * `config/legal.php`). La dirección de cada página es `legal.urls.*` si el entorno la fija (la https pública) y, si
 * no, la ruta `legal.terminos` o `legal.privacidad` de este mismo servidor. Sin ninguna versión publicada todavía
 * (base nueva sin sembrar), cae a `config/legal.php` como respaldo transitorio.
 *
 * Hasta el 2026-12-22 también exigía y guardaba la aceptación por cuenta (`sec_aceptaciones`); se retiró.
 */
final class AceptacionesLegalesEloquent implements AceptacionesLegales
{
    public function __construct(private readonly DocumentosLegalesPublicos $documentosLegales) {}

    public function vigentes(): VersionesLegales
    {
        $terminos = $this->documentosLegales->vigente('terminos');
        $privacidad = $this->documentosLegales->vigente('privacidad');

        return new VersionesLegales(
            $terminos !== null ? $terminos->version : (string) config('legal.documentos.terminos.version'),
            $terminos !== null ? $terminos->vigenteDesde : (string) config('legal.documentos.terminos.vigente_desde'),
            $this->url('terminos'),
            $privacidad !== null ? $privacidad->version : (string) config('legal.documentos.privacidad.version'),
            $privacidad !== null ? $privacidad->vigenteDesde : (string) config('legal.documentos.privacidad.vigente_desde'),
            $this->url('privacidad'),
            (int) config('legal.edad_minima', 18),
        );
    }

    private function url(string $documento): string
    {
        $configurada = config("legal.urls.{$documento}");

        return is_string($configurada) && $configurada !== '' ? $configurada : route("legal.{$documento}");
    }
}
