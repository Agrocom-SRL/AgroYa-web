<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Aplicacion\MaquinaEstados\MaquinaEstadosPenalizacion;
use App\Dominios\Calificaciones\Contratos\ConsecuenciaDeRescision;
use App\Dominios\Calificaciones\Contratos\DatosDeRescision;
use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Calificaciones\Dominio\CausaDeRescision;
use App\Dominios\Calificaciones\Dominio\TramoDeRescision;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Calcula y registra la penalización de quien rescinde (ADR 0052 y 0058). El tramo lo decide el servidor con el momento de la
 * rescisión; la causa decide si es firme (`propia`) o provisional (fuerza mayor o incumplimiento de la contraparte: cuenta en
 * el promedio, no en los puntos, hasta que un administrador decida). Es única por solicitud y parte, así que repetirla (un
 * reintento, dos pedidos a la vez) deja el mismo resultado. Se llama dentro de la transacción de la rescisión.
 */
final class PenalizarRescision implements PenalizacionesPorRescision
{
    public function __construct(
        private readonly RecalcularReputacion $reputacion,
        private readonly ParametrosDePenalizacion $parametros,
        private readonly ReincidenciaDeLaCuenta $reincidencia,
        private readonly EvaluarReincidencia $evaluar,
        private readonly MaquinaEstadosPenalizacion $estados,
    ) {}

    public function consecuencia(DatosDeRescision $datos, string $causa): ConsecuenciaDeRescision
    {
        $causaEnum = CausaDeRescision::from($causa);
        $tramo = TramoDeRescision::calcular(Carbon::now(), $datos->adjudicadaEn, $datos->inicioDesde, $datos->iniciada, $this->parametros->graciaHoras(), $this->parametros->cercanaHoras());
        $estado = $this->estadoPara($tramo, $causaEnum);

        $actual = $datos->parte === self::PROVEEDOR && $datos->proveedorId !== null
            ? $this->reputacion->promedioDeProveedor($datos->proveedorId)
            : $this->reputacion->promedioDeCliente($datos->clienteId);
        $resultante = $datos->parte === self::PROVEEDOR && $datos->proveedorId !== null
            ? $this->reputacion->promedioDeProveedor($datos->proveedorId, $tramo->peso())
            : $this->reputacion->promedioDeCliente($datos->clienteId, $tramo->peso());

        $puntosActual = $this->reincidencia->puntosFirmes($datos->cuentaUsuarioId);
        $puntosResultante = $puntosActual + ($estado === 'firme' ? $tramo->puntos() : 0);
        $nivelResultante = $this->parametros->nivelDe($puntosResultante);

        return new ConsecuenciaDeRescision(
            tramo: $tramo->value,
            peso: $tramo->peso(),
            puntos: $tramo->puntos(),
            causa: $causaEnum->value,
            estado: $estado,
            promedioActual: $actual['promedio'],
            promedioResultante: $resultante['promedio'],
            puntos90dActual: $puntosActual,
            puntos90dResultante: $puntosResultante,
            nivelActual: $this->parametros->nivelDe($puntosActual)->value,
            nivelResultante: $nivelResultante->value,
            proponeSuspension: in_array($nivelResultante->value, ['suspension_propuesta', 'revision'], true) && $estado === 'firme' && $tramo->puntos() > 0,
            // La baja de la cuenta no tiene ventana de evidencia: la resuelve conservar la cuenta o ejecutar la eliminación, no un plazo.
            horasParaEvidencia: $estado === 'provisional' && ! $causaEnum->siempreProvisional() ? $this->parametros->evidenciaHoras() : 0,
        );
    }

    public function penalizar(DatosDeRescision $datos, string $causa, int $autorUsuarioId, string $motivo): ?ConsecuenciaDeRescision
    {
        if (Penalizacion::query()->where('solicitud_id', $datos->solicitudId)->where('parte', $datos->parte)->exists()) {
            return null;
        }

        $consecuencia = $this->consecuencia($datos, $causa);

        try {
            $penalizacion = DB::transaction(fn () => $this->estados->crear([
                'solicitud_id' => $datos->solicitudId,
                'parte' => $datos->parte,
                'cliente_id' => $datos->clienteId,
                'proveedor_id' => $datos->proveedorId,
                'autor_usuario_id' => $autorUsuarioId,
                'cuenta_usuario_id' => $datos->cuentaUsuarioId,
                'tipo' => 'rescision',
                'motivo' => $motivo,
                'tramo' => $consecuencia->tramo,
                'peso' => $consecuencia->peso,
                'puntos' => $consecuencia->puntos,
                'causa' => $consecuencia->causa,
                'origen' => 'rescision',
                'evidencia_hasta' => $consecuencia->estado === 'provisional' && $consecuencia->horasParaEvidencia > 0 ? Carbon::now()->addHours($consecuencia->horasParaEvidencia) : null,
            ], $consecuencia->estado));
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($datos->parte === self::PROVEEDOR && $datos->proveedorId !== null) {
            $this->reputacion->deProveedor($datos->proveedorId);
        } elseif ($datos->parte === self::CLIENTE) {
            $this->reputacion->deCliente($datos->clienteId);
        }

        $this->evaluar->tras($penalizacion);

        return $consecuencia;
    }

    public function rescisionesDelProveedor(int $proveedorId): int
    {
        return Penalizacion::query()->vigentes()->where('proveedor_id', $proveedorId)->where('parte', self::PROVEEDOR)->count();
    }

    public function solicitudesRescindidasPorProveedor(int $proveedorId, \DateTimeInterface $desde): array
    {
        return Penalizacion::query()->vigentes()->where('proveedor_id', $proveedorId)->where('parte', self::PROVEEDOR)->where('created_at', '>=', $desde)
            ->pluck('solicitud_id')->map(fn ($id): int => (int) $id)->all();
    }

    public function rescisionesDelCliente(int $clienteId): int
    {
        return Penalizacion::query()->vigentes()->where('cliente_id', $clienteId)->where('parte', self::CLIENTE)->count();
    }

    /**
     * Una de gracia pesa 0 y no hay nada que probar: queda firme. Una causa ajena a la propia queda provisional. La baja de
     * la cuenta (ADR 0047 y 0099 §D) nunca nace firme, ni en gracia: la resuelve conservar la cuenta (firme) o ejecutar la
     * eliminación (se descarta), no el tramo.
     */
    private function estadoPara(TramoDeRescision $tramo, CausaDeRescision $causa): string
    {
        if ($causa->siempreProvisional()) {
            return 'provisional';
        }

        return $tramo === TramoDeRescision::Gracia || ! $causa->esProvisional() ? 'firme' : 'provisional';
    }
}
