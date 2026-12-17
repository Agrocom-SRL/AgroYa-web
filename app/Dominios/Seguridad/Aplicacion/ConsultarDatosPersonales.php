<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecSolicitudCambioDatos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;

/**
 * Estado de los datos personales de una cuenta de app (ADR 0088, enmendado por el 0093): los datos vigentes, si los edita
 * libre (cuenta no aprobada) o por solicitud (aprobada), si puede pedir un cambio y la solicitud pendiente o la última resuelta. El servidor decide; la app solo muestra. El alcance es la
 * cuenta del token: nunca se consulta la solicitud de otra cuenta.
 */
final class ConsultarDatosPersonales
{
    public function __construct(private readonly CuentaAprobada $aprobada) {}

    /** @return array<string, mixed>|null `null` si la cuenta no es de cliente ni de proveedor. */
    public function ejecutar(SecUser $cuenta): ?array
    {
        if (! in_array($cuenta->tipo_cuenta, [TipoCuenta::Cliente, TipoCuenta::Proveedor], true)) {
            return null;
        }

        $persona = $cuenta->persona_id !== null ? SecPersona::query()->find($cuenta->persona_id) : null;
        $ultima = SecSolicitudCambioDatos::query()
            ->where('usuario_id', $cuenta->id)
            ->orderByDesc('id')
            ->first();

        $pendiente = $ultima !== null && $ultima->estado === EstadoDeSolicitudDeCambio::Pendiente;
        $aprobada = $this->aprobada->de($cuenta);
        // Sin persona (cuenta registrada antes de pedir la cédula) siempre puede completar sus datos, aprobada o no.
        $puedeEditar = ! $aprobada || $persona === null;

        return [
            'datos' => [
                ...self::datosEditables($persona),
                'nombre_completo' => (string) $cuenta->name,
                'correo' => $cuenta->email,
                'correo_verificado' => $cuenta->correo_verificado_en !== null,
                'telefono' => $cuenta->telefono,
                'telefono_verificado' => $cuenta->telefono_verificado_en !== null,
            ],
            'cuenta_aprobada' => $aprobada,
            'datos_incompletos' => $persona === null,
            'puede_editar' => $puedeEditar,
            'puede_editar_telefono' => true,
            // Ya no hay edición única (ADR 0093): queda siempre `null` por las apps instaladas.
            'edicion_usada_en' => null,
            'puede_solicitar' => $persona !== null && ! $puedeEditar && ! $pendiente,
            'solicitud' => $ultima !== null ? self::solicitud($ultima) : null,
        ];
    }

    /**
     * Los datos que cubren la edición única y las solicitudes: nombres, apellidos y documento de identidad. El correo y el
     * celular no: se cambian verificándolos con un código (ADR 0087, paso 4).
     *
     * @return array{nombres: string|null, apellidos: string|null, documento_identidad: array{tipo: string, numero: string}|null}
     */
    public static function datosEditables(?SecPersona $persona): array
    {
        return [
            'nombres' => $persona?->nombres,
            'apellidos' => $persona?->apellidos,
            'documento_identidad' => $persona !== null ? [
                'tipo' => $persona->documento_tipo->value,
                'numero' => $persona->documento_numero,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function solicitud(SecSolicitudCambioDatos $solicitud): array
    {
        return [
            'id' => $solicitud->id,
            'estado' => $solicitud->estado->value,
            'motivo' => $solicitud->motivo,
            'datos_anteriores' => $solicitud->datos_anteriores,
            'datos_propuestos' => $solicitud->datos_propuestos,
            'motivo_rechazo' => $solicitud->motivo_rechazo,
            'creada_en' => $solicitud->created_at?->toIso8601String(),
            'resuelta_en' => $solicitud->resuelta_en?->toIso8601String(),
        ];
    }
}
