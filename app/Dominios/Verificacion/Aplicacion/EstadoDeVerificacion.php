<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\SiguientePasoDeVerificacion;
use App\Dominios\Verificacion\Contratos\DatosDocumento;
use App\Dominios\Verificacion\Contratos\EstadoDeSujeto;
use App\Dominios\Verificacion\Contratos\LecturaDocumentos;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use App\Dominios\Verificacion\Contratos\VersionesDeDocumentos;

/**
 * Implementación de {@see EstadoDeSujeto}: la misma forma que ya usaba el cliente (`VerificacionDeIdentidadController`
 * de `Solicitudes`), ahora genérica para proveedor y operador también. No calcula nada nuevo: compone lo que ya
 * exponen los contratos de este módulo, que ya soportan `TipoSujeto::Cliente` desde antes de esta fase.
 */
final class EstadoDeVerificacion implements EstadoDeSujeto
{
    public function __construct(
        private readonly VerificacionDocumental $documental,
        private readonly VersionesDeDocumentos $versiones,
        private readonly LecturaDocumentos $lectura,
    ) {}

    public function describir(string $sujetoTipo, int $sujetoId, string $estado, ?string $motivoEstado, bool $verificadaPorOficina, bool $trasSubir = false): array
    {
        $documentos = $this->lectura->de($sujetoTipo, $sujetoId);
        $faltantes = $this->documental->faltantes($sujetoTipo, $sujetoId);
        $sinSubir = $this->documental->sinSubir($sujetoTipo, $sujetoId);
        $requisitos = $this->versiones->resumen($sujetoTipo, $sujetoId);
        $vistas = self::vistasPorDocumento($requisitos);
        $estadoAprobacion = EstadoAprobacion::from($estado);

        return [
            'estado' => $estado,
            // El campo es `motivo_rechazo` (no `motivo_estado`): solo se muestra con la cuenta rechazada, igual que ya hacía el cliente.
            'motivo_rechazo' => $estadoAprobacion === EstadoAprobacion::Rechazado ? $motivoEstado : null,
            'siguiente_paso' => ($trasSubir
                ? SiguientePasoDeVerificacion::trasSubir($estadoAprobacion, $sinSubir)
                : SiguientePasoDeVerificacion::de($estadoAprobacion, $sinSubir))->value,
            'documentos_faltantes' => $faltantes,
            // Una foto en revisión ya no es tarea de la persona (igual que `GET /api/proveedores/mi`): lo pendiente
            // sale de esto, no de `documentos_faltantes`, que sigue contando lo que no tiene aprobación vigente.
            'documentos_por_subir' => $sinSubir,
            'verificada_por_oficina' => $verificadaPorOficina && $faltantes !== [],
            'requisitos' => $requisitos,
            'documentos' => array_map(static fn (DatosDocumento $documento): array => [
                'id' => $documento->id,
                'tipo' => $documento->tipo,
                'estado' => $documento->estado,
                'motivo_rechazo' => $documento->motivoRechazo,
                'subido_en' => $documento->subidoEnIso,
                'url_miniatura' => $vistas[$documento->id]['url_miniatura'] ?? null,
                'url_media' => $vistas[$documento->id]['url_media'] ?? null,
            ], $documentos),
        ];
    }

    /**
     * Las URL firmadas de vista previa de cada versión que muestra el resumen (vigente, reemplazos y versión actual), por id.
     *
     * @param  list<array<string, mixed>>  $requisitos
     * @return array<int, array{url_miniatura: ?string, url_media: ?string}>
     */
    private static function vistasPorDocumento(array $requisitos): array
    {
        $vistas = [];

        foreach ($requisitos as $requisito) {
            foreach (['vigente', 'reemplazo_pendiente', 'reemplazo_rechazado', 'version_actual'] as $clave) {
                $version = $requisito[$clave] ?? null;

                if (is_array($version) && is_int($version['id'] ?? null)) {
                    $vistas[$version['id']] = [
                        'url_miniatura' => is_string($version['url_miniatura'] ?? null) ? $version['url_miniatura'] : null,
                        'url_media' => is_string($version['url_media'] ?? null) ? $version['url_media'] : null,
                    ];
                }
            }
        }

        return $vistas;
    }
}
