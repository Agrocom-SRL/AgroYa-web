<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VersionesLegales;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;

/**
 * Versiones vigentes desde el módulo `Legal` (`leg_documentos`/`leg_versiones`, ADR 0099 punto 7 — antes vivían en
 * `config/legal.php`). La dirección de cada página es `legal.urls.*` si el entorno la fija (la https pública) y, si
 * no, la ruta `legal.terminos` o `legal.privacidad` de este mismo servidor. Sin ninguna versión publicada todavía
 * (base nueva sin sembrar), cae a `config/legal.php` como respaldo transitorio.
 *
 * La aceptación (ADR 0108) son dos filas de `sec_aceptaciones`, una por documento, con la versión y la fecha. Se
 * escriben por consulta directa y sin el identificador del dispositivo: así no queda copia en la bitácora y al eliminar
 * la cuenta no sobrevive nada. Qué cuentas deben aceptar en su primer ingreso lo dice `sec_usuarios.created_by`: es
 * nulo cuando la persona se registró sola en la app y trae al autor cuando la cuenta la creó otra.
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

    public function registrarAlCrearCuenta(int $usuarioId, TipoCuenta $app, ?string $terminosVersion, ?string $privacidadVersion): void
    {
        $vigentes = $this->vigentes();

        $this->guardar($usuarioId, $app, $terminosVersion ?: $vigentes->terminosVersion, $privacidadVersion ?: $vigentes->privacidadVersion);
    }

    public function pendientesDe(int $usuarioId): ?array
    {
        $laCreoOtraPersona = SecUser::query()->whereKey($usuarioId)->whereNotNull('created_by')->exists();

        if (! $laCreoOtraPersona || DB::table('sec_aceptaciones')->where('usuario_id', $usuarioId)->whereNull('deleted_at')->exists()) {
            return null;
        }

        $vigentes = $this->vigentes();

        return [
            'terminos' => ['version' => $vigentes->terminosVersion, 'url' => $vigentes->terminosUrl],
            'privacidad' => ['version' => $vigentes->privacidadVersion, 'url' => $vigentes->privacidadUrl],
        ];
    }

    public function aceptar(int $usuarioId, TipoCuenta $app, ?string $terminosVersion, ?string $privacidadVersion): void
    {
        if ($this->pendientesDe($usuarioId) === null) {
            return;
        }

        $vigentes = $this->vigentes();
        $campos = array_keys(array_filter([
            'terminos_version' => $terminosVersion !== $vigentes->terminosVersion,
            'privacidad_version' => $privacidadVersion !== $vigentes->privacidadVersion,
        ]));

        if ($campos !== []) {
            throw new VersionLegalDesactualizada($campos, $vigentes, 'seguridad.legal.version_desactualizada_reaceptacion');
        }

        $this->guardar($usuarioId, $app, $vigentes->terminosVersion, $vigentes->privacidadVersion);
    }

    /** Ignora la fila repetida: dos envíos a la vez dejan una sola aceptación. */
    private function guardar(int $usuarioId, TipoCuenta $app, string $terminosVersion, string $privacidadVersion): void
    {
        $ahora = now();
        $filas = [];

        foreach (['terminos' => $terminosVersion, 'privacidad' => $privacidadVersion] as $documento => $version) {
            $filas[] = [
                'usuario_id' => $usuarioId,
                'documento' => $documento,
                'version' => $version,
                'aceptado_en' => $ahora,
                'app' => $app->value,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        DB::table('sec_aceptaciones')->insertOrIgnore($filas);
    }

    private function url(string $documento): string
    {
        $configurada = config("legal.urls.{$documento}");

        return is_string($configurada) && $configurada !== '' ? $configurada : route("legal.{$documento}");
    }
}
