<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Verificacion\Contratos\CargaDocumentos;
use App\Dominios\Verificacion\Contratos\DocumentoInvalido;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * `POST /api/verificacion/documentos` (ADR 0100, puntos B.6 y D.13): sube la selfie o un lado de la cédula de
 * CUALQUIER sujeto (cliente, proveedor u operador) por el mismo contrato {@see CargaDocumentos} que ya usaba el
 * cliente. Cierra la brecha de frescura de la selfie para el proveedor y el operador: antes de esta fase, esa
 * validación solo la hacía `Solicitudes\Aplicacion\VerificacionDeCliente` para el cliente; acá queda centralizada
 * para la ruta nueva, sin importar el tipo de cuenta. La ruta vieja del proveedor (`POST /api/proveedores/documentos`)
 * sigue sin exigirla, a propósito (no se toca: rompería a la app instalada que nunca la manda).
 */
final class CargarVerificacionDeCuenta
{
    public function __construct(private readonly CargaDocumentos $cargaDocumentos) {}

    /**
     * @throws DocumentoInvalido si la selfie no es reciente o el archivo no se pudo guardar.
     */
    public function ejecutar(TipoSujeto $sujeto, int $sujetoId, string $tipo, UploadedFile $archivo, ?CarbonInterface $capturadaEn, int $usuarioId): int
    {
        if ($tipo === TipoDocumento::Selfie->value) {
            $this->exigirSelfieReciente($capturadaEn);
        } else {
            $capturadaEn = null;
        }

        return $this->cargaDocumentos->cargarVerificacion($sujeto->value, $sujetoId, $tipo, $archivo, $capturadaEn, $usuarioId);
    }

    /** La selfie se toma con la cámara en el momento: una captura vieja, del futuro o sin fecha no se acepta (ADR 0046, punto 14). */
    private function exigirSelfieReciente(?CarbonInterface $capturadaEn): void
    {
        $maxima = (int) config('verificacion.selfie.maxima_antiguedad_minutos', 10);

        if ($capturadaEn === null || $capturadaEn->lt(Carbon::now()->subMinutes($maxima)) || $capturadaEn->gt(Carbon::now()->addMinutes(2))) {
            throw new DocumentoInvalido(Texto::de('proveedores.errores.selfie_no_reciente', ['minutos' => $maxima]), 'capturada_en');
        }
    }
}
