<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Proveedores\Contratos\EscrituraDeDatosPropiosDelProveedor;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\Excepciones\EdicionDeDatosNoPermitida;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDeRespaldoCambiado;
use App\Dominios\Solicitudes\Contratos\EscrituraDeDatosPropiosDelCliente;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Editar los datos propios de la cuenta (`PATCH /api/cuenta/mis-datos`): nombres y apellidos mientras la identidad no esté
 * verificada, el correo de respaldo y la empresa de referencia opcional (ADR 0096, punto 3). No pide contraseña: las
 * cuentas de las apps no tienen (ADR 0082, enmienda del 2026-12-16) y la sesión del dispositivo, abierta con el celular
 * verificado, es la autenticación. El alcance es la cuenta del token; lo que se puede editar lo dice
 * {@see ConsultarMisDatos} (una sola fuente). `empresa` vive en `sol_clientes` y `prv_proveedores`, fuera de Seguridad:
 * se escribe por los contratos del módulo dueño (ADR 0003, regla 2), nunca por un modelo ajeno. El correo anterior
 * recibe un aviso; el correo no se escribe en la bitácora ni en logs.
 */
final class EditarMisDatos
{
    public function __construct(
        private readonly ConsultarMisDatos $consulta,
        private readonly EscrituraDeDatosPropiosDelCliente $clientes,
        private readonly EscrituraDeDatosPropiosDelProveedor $proveedores,
    ) {}

    /**
     * @param  array{nombres?: string, apellidos?: string, correo_respaldo?: string, empresa?: ?string}  $cambios
     * @return array<string, mixed>|null los datos ya actualizados (los de {@see ConsultarMisDatos}), `null` si la cuenta no es de app.
     *
     * @throws EdicionDeDatosNoPermitida
     */
    public function ejecutar(SecUser $cuenta, array $cambios): ?array
    {
        $actuales = $this->consulta->ejecutar($cuenta);

        if ($actuales === null) {
            return null;
        }

        $edicion = $actuales['edicion'];

        foreach (['nombres' => 'identidad_verificada', 'apellidos' => 'identidad_verificada', 'empresa' => 'no_editable'] as $campo => $codigo) {
            if (array_key_exists($campo, $cambios) && ! $edicion[$campo]['editable']) {
                throw new EdicionDeDatosNoPermitida($campo, (string) $edicion[$campo]['motivo'], $codigo);
            }
        }

        $correoNuevo = $cambios['correo_respaldo'] ?? null;
        $correoAnterior = $cuenta->email;

        // Cambiar aquí el correo lo deja sin verificar (ADR 0087, paso 4): si era el único contacto verificado, la cuenta se
        // quedaría sin forma de recuperarse. El correo nuevo se verifica con `POST /api/cuenta/correo/verificacion`.
        if ($correoNuevo !== null && $correoNuevo !== $correoAnterior && $cuenta->correo_verificado_en !== null && $cuenta->telefono_verificado_en === null) {
            throw new EdicionDeDatosNoPermitida('correo_respaldo', __('seguridad.contacto.ultimo_contacto_verificado'), 'ultimo_contacto_verificado');
        }

        DB::transaction(function () use ($cuenta, $cambios, $correoNuevo, $correoAnterior): void {
            $this->guardarNombre($cuenta, $cambios);
            $this->guardarEmpresa($cuenta, $cambios);

            if ($correoNuevo !== null && $correoNuevo !== $correoAnterior) {
                $cuenta->ocultarCorreoEnBitacora = true;
                $cuenta->email = $correoNuevo;
                $cuenta->email_verificado_en = null;
                $cuenta->correo_verificado_en = null;
                $cuenta->updated_by = $cuenta->id;

                try {
                    $cuenta->save();
                } catch (QueryException $excepcion) {
                    // Carrera con otra cuenta que tomó el mismo correo: el índice único es la última defensa.
                    if (IndiceUnico::violado($excepcion->getMessage(), IndiceUnico::SEC_USUARIOS_EMAIL_TIPO_CUENTA)) {
                        throw new EdicionDeDatosNoPermitida('correo_respaldo', __('seguridad.validacion.usuario_email_unico'), 'correo_en_uso');
                    }

                    throw $excepcion;
                } finally {
                    $cuenta->ocultarCorreoEnBitacora = false;
                }
            }
        });

        if ($correoNuevo !== null && $correoNuevo !== $correoAnterior && $correoAnterior !== null && $correoAnterior !== '') {
            Notification::route('mail', $correoAnterior)->notify(new CorreoDeRespaldoCambiado((string) $cuenta->name));
        }

        return $this->consulta->ejecutar($cuenta->refresh());
    }

    /** @param  array<string, mixed>  $cambios */
    private function guardarNombre(SecUser $cuenta, array $cambios): void
    {
        if (! array_key_exists('nombres', $cambios) && ! array_key_exists('apellidos', $cambios)) {
            return;
        }

        $persona = SecPersona::query()->findOrFail($cuenta->persona_id);
        $persona->nombres = $cambios['nombres'] ?? $persona->nombres;
        $persona->apellidos = $cambios['apellidos'] ?? $persona->apellidos;
        $persona->updated_by = $cuenta->id;
        $persona->save();

        // El nombre para mostrar de la cuenta sigue al de la persona. Editar no se cuenta: es libre hasta la aprobación (ADR 0093).
        $cuenta->name = trim($persona->nombres.' '.$persona->apellidos);
        $cuenta->updated_by = $cuenta->id;
        $cuenta->save();
    }

    /** @param  array<string, mixed>  $cambios */
    private function guardarEmpresa(SecUser $cuenta, array $cambios): void
    {
        if (! array_key_exists('empresa', $cambios)) {
            return;
        }

        /** @var ?string $empresa */
        $empresa = $cambios['empresa'];

        $cuenta->tipo_cuenta === TipoCuenta::Cliente
            ? $this->clientes->actualizarEmpresa($cuenta->id, $empresa, $cuenta->id)
            : $this->proveedores->actualizarEmpresa($cuenta->id, $empresa, $cuenta->id);
    }
}
