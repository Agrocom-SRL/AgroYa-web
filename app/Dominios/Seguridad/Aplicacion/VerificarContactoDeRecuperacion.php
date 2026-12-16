<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Dominio\Excepciones\ContactoEnUso;
use App\Dominios\Seguridad\Dominio\Excepciones\DemasiadosCodigos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDeRespaldoCambiado;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Agregar, cambiar y verificar desde el perfil el correo o el celular con que la persona recupera su cuenta (ADR 0087,
 * paso 4). El correo se prueba con un código del servidor atado a ese correo; el celular, con el ID token de Firebase
 * Phone Auth que la app obtiene tras validar el SMS. El contacto nuevo queda verificado y reemplaza al anterior del mismo
 * tipo, así que la cuenta nunca se queda sin un contacto verificado. Cada contacto es único por tipo de cuenta
 * (`409 correo_en_uso` / `telefono_en_uso`, sin datos de la otra cuenta). Si cambia un correo verificado, el anterior recibe
 * un aviso. El correo no se escribe en la bitácora.
 */
final class VerificarContactoDeRecuperacion
{
    public function __construct(private readonly CodigosDeVerificacion $codigos) {}

    /**
     * @param  string  $correo  ya en minúsculas.
     * @return string|null el destino enmascarado; `null` si el correo ya está verificado en esta cuenta (no se envía nada).
     *
     * @throws ContactoEnUso
     * @throws CanalNoDisponible
     * @throws DemasiadosCodigos
     */
    public function pedirCodigoDeCorreo(SecUser $cuenta, string $correo): ?string
    {
        if ($this->correoVerificado($cuenta, $correo)) {
            return null;
        }

        $this->exigirLibre($cuenta, 'email', $correo, 'correo');

        return $this->codigos->emitir($cuenta, PropositoDeCodigo::VerificarCorreo, CanalDeCodigo::Correo, $correo);
    }

    /**
     * @param  string  $correo  el mismo al que se pidió el código, en minúsculas.
     *
     * @throws CodigoInvalido
     * @throws ContactoEnUso
     */
    public function confirmarCorreo(SecUser $cuenta, string $correo, string $codigo): SecUser
    {
        $this->codigos->confirmar($cuenta, PropositoDeCodigo::VerificarCorreo, $codigo, $correo);

        $anterior = $cuenta->email;
        $anteriorVerificado = $cuenta->correo_verificado_en !== null;

        $this->guardar($cuenta, ['email' => $correo, 'correo_verificado_en' => now(), 'email_verificado_en' => now()], 'email', $correo, 'correo');

        if ($anteriorVerificado && is_string($anterior) && $anterior !== '' && mb_strtolower($anterior) !== $correo) {
            Notification::route('mail', $anterior)->notify(new CorreoDeRespaldoCambiado((string) $cuenta->name));
        }

        return $cuenta;
    }

    /**
     * @param  string  $telefono  el `phone_number` del ID token de Firebase, ya normalizado.
     *
     * @throws ContactoEnUso
     */
    public function verificarTelefono(SecUser $cuenta, string $telefono): SecUser
    {
        if ($cuenta->telefono === $telefono && $cuenta->telefono_verificado_en !== null) {
            return $cuenta;
        }

        $this->guardar($cuenta, ['telefono' => $telefono, 'telefono_verificado_en' => now()], 'telefono', $telefono, 'telefono');

        return $cuenta;
    }

    private function correoVerificado(SecUser $cuenta, string $correo): bool
    {
        return $cuenta->correo_verificado_en !== null && mb_strtolower((string) $cuenta->email) === $correo;
    }

    /**
     * @param  'correo'|'telefono'  $contacto
     *
     * @throws ContactoEnUso
     */
    private function exigirLibre(SecUser $cuenta, string $columna, string $valor, string $contacto): void
    {
        $ocupado = SecUser::query()
            ->where('tipo_cuenta', $cuenta->tipo_cuenta->value)
            ->where($columna, $valor)
            ->whereKeyNot($cuenta->id)
            ->exists();

        if ($ocupado) {
            throw new ContactoEnUso($contacto);
        }
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @param  'correo'|'telefono'  $contacto
     *
     * @throws ContactoEnUso
     */
    private function guardar(SecUser $cuenta, array $cambios, string $columna, string $valor, string $contacto): void
    {
        DB::transaction(function () use ($cuenta, $cambios, $columna, $valor, $contacto): void {
            $this->exigirLibre($cuenta, $columna, $valor, $contacto);

            $cuenta->ocultarCorreoEnBitacora = true;
            $cuenta->forceFill($cambios + ['updated_by' => $cuenta->id]);

            try {
                $cuenta->save();
            } catch (QueryException $excepcion) {
                // Carrera con otra cuenta que tomó el mismo contacto: el índice único es la última defensa.
                $indice = $columna === 'email' ? IndiceUnico::SEC_USUARIOS_EMAIL_TIPO_CUENTA : IndiceUnico::SEC_USUARIOS_TELEFONO_TIPO_CUENTA;
                if (IndiceUnico::violado($excepcion->getMessage(), $indice)) {
                    throw new ContactoEnUso($contacto);
                }

                throw $excepcion;
            } finally {
                $cuenta->ocultarCorreoEnBitacora = false;
            }
        });
    }
}
