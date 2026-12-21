<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VersionesLegales;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecAceptacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Carbon;

/**
 * Versiones vigentes desde el módulo `Legal` (`leg_documentos`/`leg_versiones`, ADR 0099 punto 7 — antes vivían en
 * `config/legal.php`) y constancia en `sec_aceptaciones` y `sec_usuarios.mayoria_declarada_en` (ADR 0046, punto 31).
 * La dirección de cada página es `legal.urls.*` si el entorno la fija (la https pública) y, si no, la ruta
 * `legal.terminos` o `legal.privacidad` de este mismo servidor. Sin ninguna versión publicada todavía (base nueva
 * sin sembrar), cae a `config/legal.php` como respaldo transitorio.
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

    public function exigirVigentes(ConstanciaDeRegistro $constancia): void
    {
        $vigentes = $this->vigentes();
        $campos = [];

        if ($constancia->terminosVersion !== $vigentes->terminosVersion) {
            $campos[] = 'acepta_terminos_version';
        }

        if ($constancia->privacidadVersion !== $vigentes->privacidadVersion) {
            $campos[] = 'acepta_privacidad_version';
        }

        if ($campos !== []) {
            throw new VersionLegalDesactualizada($campos, $vigentes);
        }
    }

    public function registrarAlCrearCuenta(int $usuarioId, ConstanciaDeRegistro $constancia): void
    {
        $ahora = Carbon::now();
        $versiones = ['terminos' => $constancia->terminosVersion, 'privacidad' => $constancia->privacidadVersion];

        foreach ($versiones as $documento => $version) {
            SecAceptacion::query()->create([
                'usuario_id' => $usuarioId,
                'documento' => $documento,
                'version' => $version,
                'version_legal_id' => $this->documentosLegales->vigente($documento)?->id,
                'aceptado_en' => $ahora,
                'app' => $constancia->app->value,
                'uuid_dispositivo' => $constancia->uuidDispositivo,
            ]);
        }

        SecUser::query()->findOrFail($usuarioId)->forceFill(['mayoria_declarada_en' => $ahora])->save();
    }

    public function pendientesDe(int $usuarioId): ?array
    {
        $vigentes = $this->vigentes();
        $versiones = ['terminos' => [$vigentes->terminosVersion, $vigentes->terminosUrl], 'privacidad' => [$vigentes->privacidadVersion, $vigentes->privacidadUrl]];
        $pendientes = [];

        foreach ($versiones as $documento => [$version, $url]) {
            $aceptadas = SecAceptacion::query()
                ->where('usuario_id', $usuarioId)
                ->where('documento', $documento)
                ->pluck('version');

            // «Más nueva que la última aceptada»: una versión aceptada igual o posterior a la vigente deja el documento al día.
            if ($aceptadas->every(fn (string $aceptada): bool => $this->clave($aceptada) < $this->clave($version))) {
                $pendientes[$documento] = ['version' => $version, 'url' => $url];
            }
        }

        return $pendientes === [] ? null : $pendientes;
    }

    public function aceptarVigentes(int $usuarioId, string $terminosVersion, string $privacidadVersion, TipoCuenta $app, ?string $uuidDispositivo): void
    {
        $vigentes = $this->vigentes();
        $campos = [];

        if ($terminosVersion !== $vigentes->terminosVersion) {
            $campos[] = 'terminos_version';
        }

        if ($privacidadVersion !== $vigentes->privacidadVersion) {
            $campos[] = 'privacidad_version';
        }

        if ($campos !== []) {
            throw new VersionLegalDesactualizada($campos, $vigentes, 'seguridad.legal.version_desactualizada_reaceptacion');
        }

        $ahora = Carbon::now();

        foreach (array_keys($this->pendientesDe($usuarioId) ?? []) as $documento) {
            SecAceptacion::query()->create([
                'usuario_id' => $usuarioId,
                'documento' => $documento,
                'version' => $documento === 'terminos' ? $terminosVersion : $privacidadVersion,
                'version_legal_id' => $this->documentosLegales->vigente($documento)?->id,
                'aceptado_en' => $ahora,
                'app' => $app->value,
                'uuid_dispositivo' => $uuidDispositivo,
            ]);
        }
    }

    /**
     * `AAAA-N` como `[año, número]` para comparar versiones; una versión mal formada vale `[0, 0]`.
     *
     * @return array{int, int}
     */
    private function clave(string $version): array
    {
        $partes = explode('-', $version) + [1 => '0'];

        return [(int) $partes[0], (int) $partes[1]];
    }

    private function url(string $documento): string
    {
        $configurada = config("legal.urls.{$documento}");

        return is_string($configurada) && $configurada !== '' ? $configurada : route("legal.{$documento}");
    }
}
