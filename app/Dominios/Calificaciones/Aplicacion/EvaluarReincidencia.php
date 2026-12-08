<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\NivelDeReincidencia;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Restriccion;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;

/**
 * Tras cada penalización firme (nueva o confirmada por un administrador) mira los puntos de la cuenta en la ventana y actúa
 * según el nivel (ADR 0057, punto 7): 1 a 2 puntos avisan; 3 a 5 bajan la prioridad (se calcula al leer, aquí solo se avisa);
 * 6 a 8 PROPONEN una suspensión de 14 días y 9 o más (o una segunda suspensión en 180 días) proponen la revisión del
 * administrador. El sistema nunca suspende: la propuesta espera a que un administrador la confirme en el panel.
 */
final class EvaluarReincidencia
{
    public function __construct(
        private readonly ReincidenciaDeLaCuenta $reincidencia,
        private readonly ParametrosDePenalizacion $parametros,
    ) {}

    public function tras(Penalizacion $penalizacion): void
    {
        if ($penalizacion->cuenta_usuario_id === null || $penalizacion->estadoEfectivo() !== 'firme' || $penalizacion->puntos === 0) {
            return;
        }

        $usuarioId = $penalizacion->cuenta_usuario_id;
        $puntos = $this->reincidencia->puntosFirmes($usuarioId);
        $nivel = $this->parametros->nivelDe($puntos);

        if (in_array($nivel, [NivelDeReincidencia::Aviso, NivelDeReincidencia::PrioridadBaja], true)) {
            event(new AvisoDeCuenta('reincidencia_aviso', "reincidencia_aviso:{$penalizacion->id}", ['puntos' => $puntos, 'nivel' => $nivel->value], $penalizacion->solicitud_id, [$usuarioId]));

            return;
        }

        if (! in_array($nivel, [NivelDeReincidencia::SuspensionPropuesta, NivelDeReincidencia::Revision], true)) {
            return;
        }

        $pendiente = Restriccion::query()->where('cuenta_usuario_id', $usuarioId)->with('resoluciones')->get()
            ->first(fn (Restriccion $r): bool => $r->resoluciones->isEmpty());

        if ($pendiente !== null) {
            // La propuesta es del sistema y aún no la decidió nadie: si la cuenta llega a la revisión, se escala la misma propuesta.
            if ($pendiente->nivel === 'suspension' && $nivel === NivelDeReincidencia::Revision) {
                $pendiente->forceFill([
                    'nivel' => 'revision',
                    'puntos' => $puntos,
                    'motivo' => "Suma {$puntos} puntos en {$this->parametros->ventanaReincidenciaDias()} días.",
                ])->save();
            }

            return;
        }

        if ($this->reincidencia->restriccionVigente($usuarioId) !== null) {
            return;
        }

        $revision = $nivel === NivelDeReincidencia::Revision || $this->reincidencia->suspensionesRecientes($usuarioId) >= 1;

        $restriccion = Restriccion::query()->create([
            'sujeto_tipo' => $penalizacion->parte,
            'cuenta_usuario_id' => $usuarioId,
            'cliente_id' => $penalizacion->parte === 'cliente' ? $penalizacion->cliente_id : null,
            'proveedor_id' => $penalizacion->parte === 'proveedor' ? $penalizacion->proveedor_id : null,
            'solicitud_id' => $penalizacion->solicitud_id,
            'nivel' => $revision ? 'revision' : 'suspension',
            'puntos' => $puntos,
            'motivo' => $revision
                ? "Suma {$puntos} puntos en {$this->parametros->ventanaReincidenciaDias()} días o ya tuvo una suspensión reciente."
                : "Suma {$puntos} puntos en {$this->parametros->ventanaReincidenciaDias()} días.",
        ]);

        event(new AvisoDeCuenta('restriccion_propuesta', "restriccion_propuesta:{$restriccion->id}", ['solicitud' => $penalizacion->solicitud_id, 'nivel' => $restriccion->nivel], $penalizacion->solicitud_id, [], true));
    }
}
