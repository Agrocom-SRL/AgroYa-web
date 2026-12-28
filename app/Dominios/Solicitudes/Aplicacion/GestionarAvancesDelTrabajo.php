<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\GeneradorDeDerivados;
use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Solicitudes\Contratos\Eventos\AvancesDelTrabajoCambiaron;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\AvanceDelTrabajo;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Fotos del avance de un trabajo (`/api/solicitudes/{id}/avances`, ADR 0104). Las sube el proveedor adjudicado, titular u
 * operador ({@see PartesDelServicio}), con el trabajo `adjudicada` o `en_ejecucion`; las leen las dos partes, también
 * después de terminar. Son opcionales: no llevan porcentaje, hectáreas ni ubicación y nunca condicionan finalizar.
 * Quien no es parte ve la solicitud como inexistente (404, invariante 5 de CLAUDE.md).
 */
final class GestionarAvancesDelTrabajo
{
    public const int LIMITE_COMENTARIO = 280;

    private const array ESTADOS_EN_CURSO = [EstadoSolicitud::Adjudicada, EstadoSolicitud::EnEjecucion];

    public function __construct(
        private readonly PartesDelServicio $partes,
        private readonly AlmacenDeMedios $almacen,
        private readonly LimiteDeMedios $limites,
        private readonly GeneradorDeDerivados $imagenes,
    ) {}

    /**
     * La más reciente primero.
     *
     * @return array{avances: list<AvanceDelTrabajo>, en_curso: bool, puede_subir: bool, maximo: int}
     *
     * @throws SolicitudInvalida
     */
    public function listar(int $usuarioId, int $solicitudId): array
    {
        $solicitud = SolicitudServicio::query()->with('cliente')->find($solicitudId) ?? throw SolicitudInvalida::solicitudAjena();
        $parte = $this->partes->de($solicitud, $usuarioId);
        $avances = array_values(AvanceDelTrabajo::query()->where('solicitud_id', $solicitudId)->orderByDesc('id')->get()->all());
        $enCurso = in_array($solicitud->estado, self::ESTADOS_EN_CURSO, true);

        return [
            'avances' => $avances,
            'en_curso' => $enCurso,
            'puede_subir' => $enCurso && $parte === PenalizacionesPorRescision::PROVEEDOR && ! $this->limites->excede('trabajo_avances', count($avances)),
            'maximo' => $this->limites->porEntidad('trabajo_avances'),
        ];
    }

    /**
     * Idempotente por `uuid_cliente`. La fila de la solicitud queda bloqueada mientras se guarda: ni dos subidas a la vez
     * pasan el tope, ni una foto entra después de finalizar. El original se guarda sin EXIF, ubicación ni otros metadatos.
     *
     * @return array{0: AvanceDelTrabajo, 1: bool} la foto y si se creó ahora (`false` = reintento del mismo uuid).
     *
     * @throws SolicitudInvalida
     * @throws EstadoNoPermiteAccion 409 si el trabajo ya no está en curso
     */
    public function subir(int $usuarioId, int $solicitudId, string $uuidCliente, UploadedFile $archivo, ?string $comentario): array
    {
        return DB::transaction(function () use ($usuarioId, $solicitudId, $uuidCliente, $archivo, $comentario): array {
            $solicitud = $this->bloquear($usuarioId, $solicitudId);
            $existente = AvanceDelTrabajo::withTrashed()->where('uuid_cliente', $uuidCliente)->first();

            if ($existente !== null) {
                if ($existente->solicitud_id !== $solicitudId || $existente->autor_usuario_id !== $usuarioId || $existente->trashed()) {
                    throw SolicitudInvalida::uuidDeAvanceEnUso();
                }

                return [$existente, false];
            }

            $this->exigirEnCurso($solicitud);

            if ($this->limites->excede('trabajo_avances', AvanceDelTrabajo::query()->where('solicitud_id', $solicitudId)->count())) {
                throw SolicitudInvalida::avancesLlenos($this->limites->porEntidad('trabajo_avances'));
            }

            $comentario = trim((string) $comentario);
            $avisar = $this->tocaAvisar($solicitudId);
            // El operador no comparte su ubicación: la foto se guarda sin sus metadatos o no se guarda (ADR 0104).
            $limpia = $this->imagenes->sinMetadatos($archivo) ?? throw SolicitudInvalida::fotoDeAvanceIlegible();
            $ruta = null;

            try {
                $ruta = $this->almacen->guardar($limpia, "servicios/{$solicitudId}/avances", $uuidCliente);
                $avance = AvanceDelTrabajo::query()->create([
                    'uuid_cliente' => $uuidCliente,
                    'solicitud_id' => $solicitudId,
                    'autor_usuario_id' => $usuarioId,
                    'archivo' => $ruta,
                    'hash' => (string) hash_file('sha256', $limpia->getRealPath()),
                    'bytes' => (int) $limpia->getSize(),
                    'comentario' => $comentario === '' ? null : $comentario,
                    'avisado_en' => $avisar ? Carbon::now() : null,
                ]);
            } catch (Throwable $falla) {
                $this->almacen->borrar($ruta);

                throw $falla;
            } finally {
                @unlink($limpia->getPathname());
            }

            $this->anunciar($solicitud, $avance, $avisar);

            return [$avance, true];
        });
    }

    /**
     * Quita una foto que subió la propia cuenta, con su archivo, mientras el trabajo está en curso.
     *
     * @throws SolicitudInvalida
     * @throws EstadoNoPermiteAccion
     */
    public function quitar(int $usuarioId, int $solicitudId, int $avanceId): void
    {
        $avance = DB::transaction(function () use ($usuarioId, $solicitudId, $avanceId): AvanceDelTrabajo {
            $solicitud = $this->bloquear($usuarioId, $solicitudId);
            $avance = AvanceDelTrabajo::query()->where('solicitud_id', $solicitudId)->where('autor_usuario_id', $usuarioId)->find($avanceId)
                ?? throw SolicitudInvalida::avanceAjeno();

            $this->exigirEnCurso($solicitud);
            $avance->delete();
            $this->anunciar($solicitud, $avance, false);

            return $avance;
        });

        // Después de confirmar: un rollback no puede dejar la foto sin su archivo.
        $this->almacen->borrar($avance->archivo);
    }

    /**
     * Las URL firmadas de corta vida (relativas: la app las une a su base). Un HEIC, HEIF o AVIF que este servidor no
     * puede convertir trae los derivados en `null`.
     *
     * @return array{url: string, url_miniatura: ?string, url_media: ?string}
     */
    public static function urls(AvanceDelTrabajo $avance): array
    {
        $vistaPrevia = GeneradorDeDerivados::conVistaPrevia($avance->archivo);

        return [
            'url' => self::url($avance->id),
            'url_miniatura' => $vistaPrevia ? self::url($avance->id, VarianteDeMedio::Miniatura) : null,
            'url_media' => $vistaPrevia ? self::url($avance->id, VarianteDeMedio::Media) : null,
        ];
    }

    private static function url(int $avanceId, VarianteDeMedio $variante = VarianteDeMedio::Original): string
    {
        return URL::temporarySignedRoute(
            'api.solicitudes.avances.archivo',
            Carbon::now()->addMinutes((int) config('solicitudes.avances.url_minutos', 15)),
            $variante === VarianteDeMedio::Original ? ['avance' => $avanceId] : ['avance' => $avanceId, 'variante' => $variante->value],
            absolute: false,
        );
    }

    /** La solicitud bloqueada, solo para su proveedor adjudicado. */
    private function bloquear(int $usuarioId, int $solicitudId): SolicitudServicio
    {
        /** @var SolicitudServicio|null $solicitud */
        $solicitud = SolicitudServicio::query()->with('cliente')->lockForUpdate()->find($solicitudId);

        if ($solicitud === null || $this->partes->de($solicitud, $usuarioId) !== PenalizacionesPorRescision::PROVEEDOR) {
            throw SolicitudInvalida::solicitudAjena();
        }

        return $solicitud;
    }

    private function exigirEnCurso(SolicitudServicio $solicitud): void
    {
        if (! in_array($solicitud->estado, self::ESTADOS_EN_CURSO, true)) {
            throw EstadoNoPermiteAccion::con('estado_no_permite_avances');
        }
    }

    /** Una tanda de fotos avisa una vez: solo si no se avisó en los últimos `solicitudes.avances.agrupar_aviso_minutos`. */
    private function tocaAvisar(int $solicitudId): bool
    {
        $desde = Carbon::now()->subMinutes(max(0, (int) config('solicitudes.avances.agrupar_aviso_minutos', 30)));

        return ! AvanceDelTrabajo::withTrashed()->where('solicitud_id', $solicitudId)->where('avisado_en', '>', $desde)->exists();
    }

    private function anunciar(SolicitudServicio $solicitud, AvanceDelTrabajo $avance, bool $avisar): void
    {
        event(new AvancesDelTrabajoCambiaron($solicitud->id, $avance->id, $solicitud->cliente->usuario_id, (int) $solicitud->proveedor_id, $avisar));
    }
}
