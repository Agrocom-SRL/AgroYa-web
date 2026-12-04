<?php

namespace App\Dominios\Seguridad\Infraestructura;

use App\Dominios\Seguridad\Contratos\AceptacionesLegales;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\VersionesLegales;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecAceptacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Carbon;

/**
 * Versiones vigentes desde `config/legal.php` y constancia en `sec_aceptaciones` y `sec_usuarios.mayoria_declarada_en`
 * (ADR 0046, punto 31). La dirección de cada página es `legal.urls.*` si el entorno la fija (la https pública) y, si
 * no, la ruta `legal.terminos` o `legal.privacidad` de este mismo servidor.
 */
final class AceptacionesLegalesEloquent implements AceptacionesLegales
{
    public function vigentes(): VersionesLegales
    {
        return new VersionesLegales(
            (string) config('legal.documentos.terminos.version'),
            (string) config('legal.documentos.terminos.vigente_desde'),
            $this->url('terminos'),
            (string) config('legal.documentos.privacidad.version'),
            (string) config('legal.documentos.privacidad.vigente_desde'),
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
                'aceptado_en' => $ahora,
                'app' => $constancia->app->value,
                'uuid_dispositivo' => $constancia->uuidDispositivo,
            ]);
        }

        SecUser::query()->findOrFail($usuarioId)->forceFill(['mayoria_declarada_en' => $ahora])->save();
    }

    private function url(string $documento): string
    {
        $configurada = config("legal.urls.{$documento}");

        return is_string($configurada) && $configurada !== '' ? $configurada : route("legal.{$documento}");
    }
}
