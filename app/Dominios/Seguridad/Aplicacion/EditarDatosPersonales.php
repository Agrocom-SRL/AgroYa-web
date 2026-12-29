<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Edición directa de los datos personales de una cuenta de app (ADR 0093, que enmienda el 0088). Mientras la cuenta no está
 * aprobada, la persona cambia nombres, apellidos y documento sin límite; aprobada, esos tres van por una solicitud
 * ({@see SolicitarCambioDeDatos}) y un cambio directo responde `409 requiere_solicitud`. El celular es un dato de contacto
 * sin verificar (ADR 0089): se cambia libre siempre, único por tipo de cuenta. El correo no se toca aquí: se cambia
 * verificándolo con un código. Todo es parcial: solo se escribe lo que llega y cambia.
 */
final class EditarDatosPersonales
{
    public function __construct(
        private readonly AplicarDatosPersonales $aplicar,
        private readonly ConsultarDatosPersonales $consulta,
        private readonly CuentaAprobada $aprobada,
    ) {}

    /**
     * @param  array{nombres?: string, apellidos?: string, documento_identidad?: array{tipo: string, numero: string}, telefono?: string}  $datos
     * @return array<string, mixed>|null el estado ya actualizado; `null` si la cuenta no es de app.
     *
     * @throws CambioDeDatosRechazado
     */
    public function ejecutar(SecUser $cuenta, array $datos): ?array
    {
        if ($this->consulta->ejecutar($cuenta) === null) {
            return null;
        }

        $aprobada = $this->aprobada->de($cuenta);
        $personales = array_intersect_key($datos, array_flip(['nombres', 'apellidos', 'documento_identidad']));

        DB::transaction(function () use ($cuenta, $datos, $personales, $aprobada): void {
            $bloqueada = SecUser::query()->lockForUpdate()->findOrFail($cuenta->id);

            if ($bloqueada->persona_id === null) {
                if ($personales !== []) {
                    $this->completarPersona($bloqueada, $personales, $cuenta->id);
                }
            } else {
                $actuales = ConsultarDatosPersonales::datosEditables(SecPersona::query()->findOrFail($bloqueada->persona_id));
                $cambios = SolicitarCambioDeDatos::soloLoQueCambia($actuales, $personales);

                if ($cambios !== [] && $aprobada) {
                    throw CambioDeDatosRechazado::de('requiere_solicitud', 409);
                }

                if ($cambios !== []) {
                    $this->aplicar->ejecutar($bloqueada, $cambios, $cuenta->id);
                }
            }

            if (isset($datos['telefono'])) {
                $this->cambiarTelefono($bloqueada->refresh(), (string) $datos['telefono'], $cuenta->id);
            }
        });

        return $this->consulta->ejecutar($cuenta->refresh());
    }

    /**
     * Una cuenta sin persona (registrada antes de pedir la cédula en el registro) la completa aquí: hacen falta los tres datos.
     * No se enlaza a una persona que ya existe con ese documento: eso lo resuelve soporte (`documento_en_uso`).
     *
     * @param  array<string, mixed>  $datos
     */
    private function completarPersona(SecUser $cuenta, array $datos, int $autorId): void
    {
        foreach (['nombres', 'apellidos', 'documento_identidad'] as $campo) {
            if (! isset($datos[$campo])) {
                throw CambioDeDatosRechazado::de('datos_incompletos', 422, $campo);
            }
        }

        $tipo = TipoDocumento::from((string) $datos['documento_identidad']['tipo']);
        $numero = TipoDocumento::normalizarNumero((string) $datos['documento_identidad']['numero']);

        if (SecPersona::query()->where('documento_tipo', $tipo->value)->where('documento_numero', $numero)->exists()) {
            throw CambioDeDatosRechazado::de('documento_en_uso', 422, 'documento_identidad');
        }

        $persona = new SecPersona([
            'documento_tipo' => $tipo,
            'documento_numero' => $numero,
            'nombres' => trim((string) $datos['nombres']),
            'apellidos' => trim((string) $datos['apellidos']),
        ]);
        $persona->created_by = $autorId;
        $persona->updated_by = $autorId;
        $persona->save();

        $cuenta->persona_id = $persona->id;
        $cuenta->name = trim($persona->nombres.' '.$persona->apellidos);
        $cuenta->updated_by = $autorId;
        $cuenta->save();
    }

    /** El celular es único por tipo de cuenta (ADR 0046) y queda sin verificar (ADR 0089). */
    private function cambiarTelefono(SecUser $cuenta, string $crudo, int $autorId): void
    {
        $telefono = NumeroDeTelefono::normalizar($crudo);

        if ($telefono === null || $telefono === $cuenta->telefono) {
            return;
        }

        $enUso = SecUser::query()
            ->where('tipo_cuenta', $cuenta->tipo_cuenta->value)
            ->where('telefono', $telefono)
            ->whereKeyNot($cuenta->id)
            ->exists();

        if ($enUso) {
            throw CambioDeDatosRechazado::de('telefono_en_uso', 422, 'telefono');
        }

        $cuenta->telefono = $telefono;
        $cuenta->telefono_verificado_en = null;
        $cuenta->updated_by = $autorId;

        try {
            $cuenta->save();
        } catch (QueryException $excepcion) {
            // Carrera con otra cuenta que tomó el mismo celular: el índice único es la última defensa.
            if (IndiceUnico::violado($excepcion->getMessage(), IndiceUnico::SEC_USUARIOS_TELEFONO_TIPO_CUENTA)) {
                throw CambioDeDatosRechazado::de('telefono_en_uso', 422, 'telefono');
            }

            throw $excepcion;
        }
    }
}
