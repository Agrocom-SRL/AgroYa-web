<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Aplicacion\MaquinaEstados\MaquinaEstadosPenalizacion;
use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Dominio\TransicionesPenalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\PenalizacionResolucion;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\LecturaServicios;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador resuelve una penalización provisional (ADR 0058, punto 5): la EXONERA (deja de contar), la CONFIRMA (pasa
 * a firme y suma sus puntos) o, si la causa fue el incumplimiento de la contraparte y queda probado, la TRASLADA: exonera
 * a quien rescindió y registra una penalización igual a la contraparte, con el administrador como autor. La resolución es
 * un registro propio del administrador; la penalización original no se edita. Una sola resolución por penalización.
 */
final class ResolverPenalizacion
{
    public const string EXONERADA = 'exonerada';

    public const string CONFIRMADA = 'confirmada';

    public const string TRASLADADA = 'trasladada';

    public function __construct(
        private readonly RecalcularReputacion $reputacion,
        private readonly EvaluarReincidencia $evaluar,
        private readonly LecturaServicios $servicios,
        private readonly LecturaProveedores $proveedores,
        private readonly MaquinaEstadosPenalizacion $estados,
    ) {}

    /** @throws CalificacionInvalida */
    public function ejecutar(int $adminId, int $penalizacionId, string $decision, string $motivo): PenalizacionResolucion
    {
        $motivo = TextoLibre::sanear($motivo);

        if ($motivo === null || mb_strlen($motivo) < 10) {
            throw CalificacionInvalida::motivoRequerido();
        }

        if (! TransicionesPenalizacion::decisionValida($decision)) {
            throw CalificacionInvalida::decisionInvalida();
        }

        $resolucion = DB::transaction(function () use ($adminId, $penalizacionId, $decision, $motivo): PenalizacionResolucion {
            /** @var Penalizacion|null $penalizacion */
            $penalizacion = Penalizacion::query()->lockForUpdate()->find($penalizacionId);

            if ($penalizacion === null) {
                throw CalificacionInvalida::penalizacionInexistente();
            }

            if (! $this->estados->admiteResolucion($penalizacion) || $penalizacion->resolucion()->exists()) {
                throw CalificacionInvalida::penalizacionYaResuelta();
            }

            if ($decision === self::TRASLADADA && $penalizacion->causa !== 'incumplimiento_contraparte') {
                throw CalificacionInvalida::decisionInvalida();
            }

            $resolucion = PenalizacionResolucion::query()->create([
                'penalizacion_id' => $penalizacion->id,
                'decision' => $decision,
                'motivo' => $motivo,
                'autor_usuario_id' => $adminId,
            ]);

            $penalizacion->unsetRelation('resolucion');

            if ($decision === self::TRASLADADA) {
                $this->trasladar($penalizacion, $adminId, $motivo);
            }

            $this->recalcular($penalizacion);

            if ($decision === self::CONFIRMADA) {
                $this->evaluar->tras($penalizacion->fresh(['resolucion']));
            }

            return $resolucion;
        });

        return $resolucion;
    }

    private function trasladar(Penalizacion $original, int $adminId, string $motivo): void
    {
        $parteContraria = $original->parte === PenalizacionesPorRescision::CLIENTE ? PenalizacionesPorRescision::PROVEEDOR : PenalizacionesPorRescision::CLIENTE;

        $cuenta = $parteContraria === PenalizacionesPorRescision::CLIENTE
            ? $this->servicios->datos($original->solicitud_id)?->clienteUsuarioId
            : ($original->proveedor_id === null ? null : $this->proveedores->proveedor($original->proveedor_id)?->usuarioTitularId);

        $nueva = $this->estados->crear([
            'solicitud_id' => $original->solicitud_id,
            'parte' => $parteContraria,
            'cliente_id' => $original->cliente_id,
            'proveedor_id' => $original->proveedor_id,
            'autor_usuario_id' => $adminId,
            'cuenta_usuario_id' => $cuenta,
            'tipo' => 'rescision',
            'motivo' => $motivo,
            'tramo' => $original->tramo,
            'peso' => $original->peso,
            'puntos' => $original->puntos,
            'causa' => 'propia',
            'origen' => 'resolucion_admin',
        ], TransicionesPenalizacion::FIRME);

        $this->recalcularParte($parteContraria, $nueva);
        $this->evaluar->tras($nueva);
    }

    private function recalcular(Penalizacion $penalizacion): void
    {
        $this->recalcularParte($penalizacion->parte, $penalizacion);
    }

    private function recalcularParte(string $parte, Penalizacion $penalizacion): void
    {
        if ($parte === PenalizacionesPorRescision::PROVEEDOR && $penalizacion->proveedor_id !== null) {
            $this->reputacion->deProveedor($penalizacion->proveedor_id);
        } elseif ($parte === PenalizacionesPorRescision::CLIENTE) {
            $this->reputacion->deCliente($penalizacion->cliente_id);
        }
    }
}
