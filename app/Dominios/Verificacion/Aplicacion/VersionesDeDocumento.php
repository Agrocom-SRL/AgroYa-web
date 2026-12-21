<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\ArchivoDeMedio;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Verificacion\Aplicacion\MaquinaEstados\MaquinaEstadosDocumento;
use App\Dominios\Verificacion\Contratos\DocumentoInvalido;
use App\Dominios\Verificacion\Contratos\VersionesDeDocumentos;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\ReglasDeVersionesDeDocumento;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Lee y retira las versiones de los documentos de un sujeto (ADR 0073). Las reglas viven en
 * {@see ReglasDeVersionesDeDocumento}; los cambios de estado, en {@see MaquinaEstadosDocumento}.
 *
 * Las URL de vista previa son rutas firmadas de corta vida que solo emite el servidor (`documentos.vista_url_minutos`):
 * la app las usa tal cual y no recibe nunca el original ni la ruta del archivo.
 */
final class VersionesDeDocumento implements VersionesDeDocumentos
{
    public function __construct(
        private readonly EstadoDocumentalDeSujeto $documentos,
        private readonly ResolverSujeto $sujetos,
        private readonly MaquinaEstadosDocumento $estados,
        private readonly AnunciarDocumentosDeCuenta $anuncio,
    ) {}

    public function resumen(string $sujetoTipo, int $sujetoId): array
    {
        $sujeto = TipoSujeto::from($sujetoTipo);
        $cuentaAprobada = $this->cuentaAprobada($sujeto, $sujetoId);

        /** @var Collection<int, Documento> $todos */
        $todos = Documento::query()->where('sujeto_tipo', $sujeto->value)->where('sujeto_id', $sujetoId)->orderByDesc('id')->get();
        $catalogo = $this->documentos->requisitos();
        // Un requisito que cubre un documento histórico aprobado (ADR 0098) no se lista como pendiente: el histórico se ve como aprobado.
        $cubiertos = $catalogo->cubiertosPorHistoricos($sujeto, $todos->map(static fn (Documento $d): array => [
            'tipo' => $d->tipo->value,
            'estado' => $d->estado->value,
            'vence_en' => $d->vence_en?->format('Y-m-d'),
        ])->values()->all(), new DateTimeImmutable('today'));
        $obligatorios = array_values(array_diff(array_map(static fn ($tipo): string => $tipo->value, $catalogo->paraSujeto($sujeto)), $cubiertos));
        $tipos = array_values(array_unique([...$obligatorios, ...$todos->map(static fn (Documento $d): string => $d->tipo->value)->all()]));

        $requisitos = [];

        foreach ($tipos as $tipo) {
            $paginas = max(1, (int) config('proveedores.paginas_por_requisito.'.$tipo, 1));

            for ($pagina = 1; $pagina <= $paginas; $pagina++) {
                $versiones = $todos->filter(static fn (Documento $d): bool => $d->tipo->value === $tipo && $d->pagina === $pagina)->values();
                $requisitos[] = $this->requisito($tipo, $pagina, in_array($tipo, $obligatorios, true), $versiones, $cuentaAprobada);
            }
        }

        return $requisitos;
    }

    public function anular(string $sujetoTipo, int $sujetoId, int $documentoId, int $usuarioId): void
    {
        $sujeto = TipoSujeto::from($sujetoTipo);
        $cuentaAprobada = $this->cuentaAprobada($sujeto, $sujetoId);

        try {
            DB::transaction(function () use ($sujeto, $sujetoId, $documentoId, $usuarioId, $cuentaAprobada): void {
                $documento = Documento::query()
                    ->where('sujeto_tipo', $sujeto->value)->where('sujeto_id', $sujetoId)
                    ->lockForUpdate()->find($documentoId);

                if ($documento === null) {
                    throw RegistroInvalido::sujetoAjeno();
                }

                if (! ReglasDeVersionesDeDocumento::puedeAnular($documento->estado, $documento->reemplaza_a_id !== null, $cuentaAprobada)) {
                    throw RegistroInvalido::documentoNoSePuedeAnular();
                }

                $this->estados->anular($documento, $usuarioId);
            });
        } catch (RegistroInvalido $excepcion) {
            throw new DocumentoInvalido($excepcion->getMessage(), 'documento', $excepcion->esAjeno);
        }

        $this->anuncio->ejecutar($sujeto, $sujetoId);
    }

    /**
     * @param  Collection<int, Documento>  $versiones  Las de un requisito y página, de la más reciente a la más antigua.
     * @return array<string, mixed>
     */
    private function requisito(string $tipo, int $pagina, bool $obligatorio, Collection $versiones, bool $cuentaAprobada): array
    {
        $vigente = $versiones->first(static fn (Documento $d): bool => $d->estado === EstadoDocumento::Aprobado);
        $pendiente = $versiones->first(static fn (Documento $d): bool => $d->estado === EstadoDocumento::EnRevision);
        $actual = $vigente ?? $pendiente ?? $versiones->first(static fn (Documento $d): bool => ! $d->estado->esHistoria());

        // El último reemplazo rechazado se muestra solo si es más nuevo que el vigente y no hay otro esperando.
        $rechazado = ($vigente !== null && $pendiente === null)
            ? $versiones->first(static fn (Documento $d): bool => $d->estado === EstadoDocumento::Rechazado && $d->reemplaza_a_id === $vigente->id)
            : null;

        $estado = match (true) {
            $vigente !== null => EstadoDocumento::Aprobado->version(),
            $actual === null => 'sin_subir',
            default => $actual->estado->version(),
        };

        return [
            'tipo' => $tipo,
            'pagina' => $pagina,
            'obligatorio' => $obligatorio,
            'estado' => $estado,
            'vigente' => $vigente === null ? null : $this->version($vigente, $cuentaAprobada),
            // Una primera versión sin vigente es la versión actual y no un «reemplazo»: el reemplazo existe solo con vigente.
            'reemplazo_pendiente' => $vigente !== null && $pendiente !== null ? $this->version($pendiente, $cuentaAprobada) : null,
            'reemplazo_rechazado' => $rechazado === null ? null : $this->version($rechazado, $cuentaAprobada),
            'version_actual' => $actual === null ? null : $this->version($actual, $cuentaAprobada),
            'puede_subir' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function version(Documento $documento, bool $cuentaAprobada): array
    {
        $archivo = ArchivoDeMedio::de(
            ruta: $documento->archivo_ref,
            disco: (string) config('proveedores.disco_documentos', 'local'),
            nombreVisible: __('proveedores.documentos.tipo.'.$documento->tipo->value),
            mime: $documento->mime,
            peso: $documento->bytes,
            url: static fn (VarianteDeMedio $variante): string => self::urlFirmada($documento->id, $variante),
        );

        return [
            'id' => $documento->id,
            'estado' => $documento->estado->value,
            'version' => $documento->estado->version(),
            'es_vigente' => $documento->estado === EstadoDocumento::Aprobado,
            'es_reemplazo' => $documento->reemplaza_a_id !== null,
            'reemplaza_a_id' => $documento->reemplaza_a_id,
            'motivo_rechazo' => $documento->motivo_rechazo,
            'vence_en' => $documento->vence_en?->toDateString(),
            'subido_en' => $documento->created_at->toIso8601String(),
            'subido_por' => $documento->origen_subida,
            'verificado_en' => $documento->revisado_en?->toIso8601String(),
            'bytes' => $documento->bytes,
            'tipo_archivo' => $archivo->tipo,
            'tiene_vista_previa' => $archivo->tieneVistaPrevia,
            'url_miniatura' => $archivo->urlMiniatura,
            'url_media' => $archivo->urlMedia,
            'acciones' => [
                'puede_reemplazar' => ReglasDeVersionesDeDocumento::puedeReemplazar($documento->estado),
                'puede_anular' => ReglasDeVersionesDeDocumento::puedeAnular($documento->estado, $documento->reemplaza_a_id !== null, $cuentaAprobada),
            ],
        ];
    }

    /** URL relativa y firmada de una vista previa; el original nunca se entrega a la app. */
    public static function urlFirmada(int $documentoId, VarianteDeMedio $variante): string
    {
        return URL::temporarySignedRoute(
            'api.documentos.vista',
            Carbon::now()->addMinutes((int) config('proveedores.vista_previa_url_minutos', 15)),
            ['documento' => $documentoId, 'variante' => $variante === VarianteDeMedio::Miniatura ? 'miniatura' : 'media'],
            absolute: false,
        );
    }

    private function cuentaAprobada(TipoSujeto $sujeto, int $sujetoId): bool
    {
        return $this->sujetos->ejecutar($sujeto, $sujetoId)?->estado === 'aprobado';
    }
}
