<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;

/**
 * La única edición directa de los datos personales de una cuenta de app (ADR 0088). Gasta la edición en la misma transacción
 * que guarda, con la fila de la cuenta bloqueada: de dos peticiones a la vez, la segunda responde `409 edicion_agotada`. No
 * depende de la aprobación de la cuenta: una cuenta en revisión también edita.
 */
final class EditarDatosPersonalesUnaVez
{
    public function __construct(
        private readonly AplicarDatosPersonales $aplicar,
        private readonly ConsultarDatosPersonales $consulta,
    ) {}

    /**
     * @param  array{nombres: string, apellidos: string, documento_identidad: array{tipo: string, numero: string}}  $datos
     * @return array<string, mixed>|null el estado ya actualizado; `null` si la cuenta no es de app.
     *
     * @throws CambioDeDatosRechazado
     */
    public function ejecutar(SecUser $cuenta, array $datos): ?array
    {
        if ($this->consulta->ejecutar($cuenta) === null) {
            return null;
        }

        if ($cuenta->persona_id === null) {
            throw CambioDeDatosRechazado::de('sin_persona', 409);
        }

        DB::transaction(function () use ($cuenta, $datos): void {
            $bloqueada = SecUser::query()->lockForUpdate()->findOrFail($cuenta->id);

            if ($bloqueada->datos_editados_en !== null) {
                throw CambioDeDatosRechazado::de('edicion_agotada', 409);
            }

            $this->aplicar->ejecutar($bloqueada, $datos, $cuenta->id);

            $bloqueada->refresh();
            $bloqueada->datos_editados_en = now();
            $bloqueada->updated_by = $cuenta->id;
            $bloqueada->save();
        });

        return $this->consulta->ejecutar($cuenta->refresh());
    }
}
