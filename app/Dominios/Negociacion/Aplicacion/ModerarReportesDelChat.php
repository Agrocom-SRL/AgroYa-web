<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Eloquent\Bitacora;
use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosReporte;
use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatRevisado;
use App\Dominios\Negociacion\Dominio\EstadoDeReporte;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Dominio\ObjetoDeReporte;
use App\Dominios\Negociacion\Dominio\ResolucionDeReporte;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo que soporte hace con los reportes del chat desde el panel (ADR 0047, puntos 16 y 17): ver la cola, leer lo reportado y
 * resolver con motivo y autor.
 *
 * La lectura está acotada: solo el rango que el reporte autoriza (el mensaje y los 10 anteriores y 10 posteriores, o los
 * últimos 50 si se reportó la conversación; `config/moderacion.php`), solo mientras el reporte está abierto, y cada lectura
 * deja una fila en la bitácora (quién, reporte y rango; nunca el contenido). Resolver cierra ese acceso. El permiso del panel
 * lo verifica el controlador antes de llegar aquí.
 */
final class ModerarReportesDelChat
{
    /** Los valores válidos de `reportante_rol`: un valor ajeno al filtro se ignora, como con `estado`. */
    private const array ROLES_REPORTANTE = ['cliente', 'proveedor'];

    public function __construct(
        private readonly AlmacenDeMedios $almacen,
        private readonly MaquinaEstadosReporte $estados,
    ) {}

    /**
     * La cola: lo abierto primero (el más viejo antes) y luego lo resuelto (lo último antes). La búsqueda es por número de
     * reporte, de servicio o por el detalle. Se puede filtrar por quien reportó (cliente o proveedor).
     *
     * @return LengthAwarePaginator<int, Reporte>
     */
    public function listar(?string $estado, ?string $busqueda = null, ?string $reportantePor = null, int $porPagina = 20): LengthAwarePaginator
    {
        return Reporte::query()
            ->when(EstadoDeReporte::tryFrom((string) $estado) !== null, fn ($q) => $q->where('estado', $estado))
            ->when($busqueda !== null && $busqueda !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('id', ctype_digit($busqueda) ? (int) $busqueda : 0)
                ->orWhere('solicitud_id', ctype_digit($busqueda) ? (int) $busqueda : 0)
                ->orWhere('detalle', 'like', '%'.addcslashes($busqueda, '%_\\').'%')))
            ->when(in_array($reportantePor, self::ROLES_REPORTANTE, true), fn ($q) => $q->where('reportante_rol', $reportantePor))
            ->orderByRaw("CASE WHEN estado = 'abierto' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN estado = 'abierto' THEN id ELSE -id END")
            ->paginate($porPagina);
    }

    /** @throws NegociacionInvalida `reporte_ajeno` (404) */
    public function reporte(int $reporteId): Reporte
    {
        return Reporte::query()->find($reporteId) ?? throw NegociacionInvalida::ajeno('reporte_ajeno');
    }

    /**
     * Los mensajes que el reporte autoriza a leer, o una lista vacía si ya está resuelto. Deja la constancia de la lectura.
     *
     * @return Collection<int, Mensaje>
     */
    public function leerContexto(int $lectorUsuarioId, Reporte $reporte): Collection
    {
        if (! $reporte->estaAbierto() || ! $reporte->consentimiento_lectura) {
            return new Collection;
        }

        $mensajes = $this->rango($reporte);

        Bitacora::query()->create([
            'usuario_id' => $lectorUsuarioId,
            'tabla' => 'neg_reportes',
            'registro_id' => $reporte->id,
            'accion' => AccionBitacora::Descargado,
            'antes' => null,
            'despues' => [
                'lectura' => 'reporte_chat',
                'solicitud_id' => $reporte->solicitud_id,
                'mensajes' => $mensajes->count(),
                'desde_mensaje_id' => $mensajes->first()?->id,
                'hasta_mensaje_id' => $mensajes->last()?->id,
            ],
            'zona_horaria' => DB::table('sec_usuario_preferencias')->where('usuario_id', $lectorUsuarioId)->value('zona_horaria'),
        ]);

        return $mensajes;
    }

    /**
     * La ruta de una foto del rango reportado, para que soporte la vea. Fuera del rango, o con el reporte resuelto, es 404.
     *
     * @throws NegociacionInvalida `evidencia_ajena` (404)
     */
    public function rutaDeFoto(Reporte $reporte, int $mensajeId, VarianteDeMedio $variante = VarianteDeMedio::Media): string
    {
        if (! $reporte->estaAbierto() || ! $this->rango($reporte)->contains('id', $mensajeId)) {
            throw NegociacionInvalida::ajeno('evidencia_ajena');
        }

        $mensaje = Mensaje::query()->where('tipo', 'foto')->find($mensajeId) ?? throw NegociacionInvalida::ajeno('evidencia_ajena');

        return $this->almacen->rutaAbsoluta($mensaje->archivo, $variante) ?? throw NegociacionInvalida::ajeno('evidencia_ajena');
    }

    /**
     * Cierra el reporte con la decisión de soporte. `contenido_ocultado` oculta el mensaje o la foto reportados y solo vale para
     * un reporte de mensaje. Resolver libera la clave: quien reportó puede volver a reportar lo mismo. A quien reportó le llega
     * `reporte_revisado`, sin la resolución.
     *
     * @throws NegociacionInvalida `reporte_ajeno` (404), `reporte_resuelto` (409), `resolucion_invalida` o `motivo_requerido` (422)
     */
    public function resolver(int $actorUsuarioId, int $reporteId, string $resolucion, string $motivo): Reporte
    {
        $decision = ResolucionDeReporte::tryFrom($resolucion) ?? throw NegociacionInvalida::dato('resolucion_invalida', 'resolucion');
        $motivo = trim($motivo);

        if (mb_strlen($motivo) < 3 || mb_strlen($motivo) > 500) {
            throw NegociacionInvalida::dato('motivo_requerido', 'motivo');
        }

        return DB::transaction(function () use ($actorUsuarioId, $reporteId, $decision, $motivo): Reporte {
            $reporte = Reporte::query()->lockForUpdate()->find($reporteId) ?? throw NegociacionInvalida::ajeno('reporte_ajeno');

            if ($decision === ResolucionDeReporte::ContenidoOcultado) {
                if ($reporte->objeto !== ObjetoDeReporte::Mensaje || $reporte->mensaje_id === null) {
                    throw NegociacionInvalida::dato('ocultar_requiere_mensaje', 'resolucion');
                }

                Mensaje::query()->whereKey($reporte->mensaje_id)->update(['oculto_en' => Carbon::now()]);
            }

            $resuelto = $this->estados->resolver($reporte, $decision, $motivo, $actorUsuarioId);

            event(new ReporteDelChatRevisado($resuelto->id, $resuelto->solicitud_id, $resuelto->reportante_usuario_id));

            return $resuelto;
        });
    }

    /** @return Collection<int, Mensaje> en orden de creación */
    private function rango(Reporte $reporte): Collection
    {
        if ($reporte->objeto === ObjetoDeReporte::Conversacion || $reporte->mensaje_id === null) {
            return Mensaje::query()->where('solicitud_id', $reporte->solicitud_id)->orderByDesc('id')
                ->limit(max(1, (int) config('moderacion.mensajes_conversacion', 50)))->get()->reverse()->values();
        }

        $contexto = max(0, (int) config('moderacion.contexto_mensajes', 10));
        $antes = Mensaje::query()->where('solicitud_id', $reporte->solicitud_id)->where('id', '<', $reporte->mensaje_id)->orderByDesc('id')->limit($contexto)->get()->reverse();
        $despues = Mensaje::query()->where('solicitud_id', $reporte->solicitud_id)->where('id', '>', $reporte->mensaje_id)->orderBy('id')->limit($contexto)->get();
        $reportado = Mensaje::query()->where('solicitud_id', $reporte->solicitud_id)->whereKey($reporte->mensaje_id)->get();

        return $antes->concat($reportado)->concat($despues)->values();
    }
}
