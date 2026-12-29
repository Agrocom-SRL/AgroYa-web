<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;

final class EliminarCuentaDesdeElPanel implements EliminacionPorAdministrador
{
    /** @param  iterable<ParticipanteDeEliminacion>  $participantes */
    public function __construct(private readonly iterable $participantes, private readonly AnonimizarCuentaDeSeguridad $seguridad) {}

    public function impedimentos(int $usuarioId): array
    {
        $motivos = [];
        foreach ($this->participantes as $participante) {
            array_push($motivos, ...$participante->impedimentos($usuarioId));
        }

        return array_values(array_unique($motivos));
    }

    public function eliminar(int $usuarioId): void
    {
        DB::transaction(function () use ($usuarioId): void {
            $usuario = SecUser::query()->lockForUpdate()->findOrFail($usuarioId);

            if (DB::table('sec_eliminaciones')->where('usuario_id', $usuarioId)->where('estado', 'ejecutada')->exists()) {
                return;
            }

            foreach ($this->participantes as $participante) {
                $participante->alSolicitar($usuarioId);
            }
            foreach ($this->participantes as $participante) {
                $participante->anonimizar($usuarioId);
            }
            $this->seguridad->ejecutar($usuarioId);

            // Un pedido propio en curso queda resuelto por esta eliminación.
            DB::table('sec_eliminaciones')->where('usuario_id', $usuarioId)->whereIn('estado', ['solicitada', 'pospuesta'])
                ->update(['estado' => 'ejecutada', 'ejecutada_en' => now(), 'updated_at' => now()]);
            if (! DB::table('sec_eliminaciones')->where('usuario_id', $usuarioId)->where('estado', 'ejecutada')->exists()) {
                DB::table('sec_eliminaciones')->insert([
                    'usuario_id' => $usuarioId, 'tipo_cuenta' => $usuario->tipo_cuenta?->value, 'origen' => 'oficina', 'estado' => 'ejecutada',
                    'solicitada_en' => now(), 'ejecutar_desde' => now(), 'ejecutada_en' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function esPropiaODelPanel(int $usuarioId, int $actorUsuarioId): bool
    {
        $cuenta = SecUser::query()->find($usuarioId);
        $actor = SecUser::query()->find($actorUsuarioId);

        return $cuenta === null || $usuarioId === $actorUsuarioId || $cuenta->tipo_cuenta?->esDeApp() !== true
            || ($cuenta->persona_id !== null && $cuenta->persona_id === $actor?->persona_id);
    }
}
