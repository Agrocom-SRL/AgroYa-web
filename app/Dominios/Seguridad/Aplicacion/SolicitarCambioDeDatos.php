<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitudCambioDatos;
use App\Dominios\Seguridad\Contratos\Eventos\CambioDeDatosSolicitado;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\EstadoDeSolicitudDeCambio;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecSolicitudCambioDatos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;

/**
 * Pedir un cambio de datos personales de una cuenta ya aprobada (ADR 0088, enmendado por el 0093: antes de la aprobación la
 * persona edita libre y esto responde `409 edicion_disponible`). Guarda los datos de antes y los propuestos
 * (solo los campos que cambian) con el motivo de la persona; un administrador la aprueba o la rechaza. A lo sumo una pendiente
 * por cuenta, con la fila de la cuenta bloqueada para que dos pedidos a la vez no creen dos.
 */
final class SolicitarCambioDeDatos
{
    public function __construct(
        private readonly MaquinaEstadosSolicitudCambioDatos $maquina,
        private readonly CuentaAprobada $aprobada,
    ) {}

    /**
     * @param  array{nombres?: string, apellidos?: string, documento_identidad?: array{tipo: string, numero: string}}  $propuestos
     * @return array<string, mixed>|null la solicitud creada; `null` si la cuenta no es de app.
     *
     * @throws CambioDeDatosRechazado
     */
    public function ejecutar(SecUser $cuenta, string $motivo, array $propuestos): ?array
    {
        if (! in_array($cuenta->tipo_cuenta, [TipoCuenta::Cliente, TipoCuenta::Proveedor], true)) {
            return null;
        }

        if ($cuenta->persona_id === null) {
            throw CambioDeDatosRechazado::de('sin_persona', 409);
        }

        if (! $this->aprobada->de($cuenta)) {
            throw CambioDeDatosRechazado::de('edicion_disponible', 409);
        }

        $solicitud = DB::transaction(function () use ($cuenta, $motivo, $propuestos): SecSolicitudCambioDatos {
            SecUser::query()->lockForUpdate()->findOrFail($cuenta->id);

            $abierta = SecSolicitudCambioDatos::query()
                ->where('usuario_id', $cuenta->id)
                ->where('estado', EstadoDeSolicitudDeCambio::Pendiente->value)
                ->exists();

            if ($abierta) {
                throw CambioDeDatosRechazado::de('solicitud_abierta', 409);
            }

            $actuales = ConsultarDatosPersonales::datosEditables(SecPersona::query()->findOrFail($cuenta->persona_id));
            $cambios = self::soloLoQueCambia($actuales, $propuestos);

            if ($cambios === []) {
                throw CambioDeDatosRechazado::de('sin_cambios', 422, 'datos');
            }

            return $this->maquina->solicitar([
                'usuario_id' => $cuenta->id,
                'motivo' => trim($motivo),
                'datos_anteriores' => array_intersect_key($actuales, $cambios),
                'datos_propuestos' => $cambios,
            ]);
        });

        event(new CambioDeDatosSolicitado($solicitud->id, $cuenta->id));

        return ConsultarDatosPersonales::solicitud($solicitud->refresh());
    }

    /**
     * @param  array<string, mixed>  $actuales
     * @param  array<string, mixed>  $propuestos
     * @return array<string, mixed>
     */
    public static function soloLoQueCambia(array $actuales, array $propuestos): array
    {
        $cambios = [];

        foreach (['nombres', 'apellidos'] as $campo) {
            if (isset($propuestos[$campo]) && trim((string) $propuestos[$campo]) !== $actuales[$campo]) {
                $cambios[$campo] = trim((string) $propuestos[$campo]);
            }
        }

        if (isset($propuestos['documento_identidad'])) {
            $documento = [
                'tipo' => (string) $propuestos['documento_identidad']['tipo'],
                'numero' => TipoDocumento::normalizarNumero((string) $propuestos['documento_identidad']['numero']),
            ];

            if ($documento !== $actuales['documento_identidad']) {
                $cambios['documento_identidad'] = $documento;
            }
        }

        return $cambios;
    }
}
