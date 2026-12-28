<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RegistrarEventoDeBitacora;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionTotalImposible;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\ResumenDeAprobacionTotal;
use App\Dominios\Compartido\Dominio\TransicionesAprobacion;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Flota\Contratos\AprobacionTotalDeFlota;
use App\Dominios\Flota\Contratos\FlotaDeLaCuenta;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * «Aprobar todo» de un operador (ADR 0103): sus documentos, su cuenta, su proveedor y sus drones, con o sin fotos, y un equipo apto
 * al final. Sirve en una cuenta pendiente, en una rechazada y en una ya aprobada a la que le quedó algo. Todo en una transacción: si
 * algo no puede quedar aprobado, no cambia nada y la excepción dice qué.
 *
 * Aprueba también lo rechazado, porque {@see resumen()} se lo muestra antes al administrador. No rehabilita lo suspendido ni lo dado
 * de baja.
 */
final class AprobarTodoDelOperador
{
    private const string OPERADOR = 'operador';

    public function __construct(
        private readonly ResolverAprobacion $aprobacion,
        private readonly VerificacionDocumental $documentos,
        private readonly FlotaDeLaCuenta $flota,
        private readonly AprobacionTotalDeFlota $aprobacionDeFlota,
        private readonly RecordarDocumentosDeOperadores $recordatorio,
        private readonly RegistrarEventoDeBitacora $bitacora,
    ) {}

    public function resumen(Operador $operador): ResumenDeAprobacionTotal
    {
        $proveedor = $operador->proveedor;

        if (! $this->admite($operador->estado) || ! $this->admite($proveedor->estado)) {
            return new ResumenDeAprobacionTotal(disponible: false);
        }

        $porAprobar = $this->cuentas($operador, $proveedor);
        $faltan = [];
        $noSeTocan = [];

        foreach ($this->documentos->enRevision(self::OPERADOR, $operador->id) as $tipo) {
            $porAprobar[] = Texto::de('proveedores.documentos.tipo.'.$tipo);
        }

        foreach ($this->documentos->requisitosDe(self::OPERADOR, $operador->id) as $requisito) {
            $nombre = Texto::de('proveedores.documentos.tipo.'.$requisito['codigo']);

            if ($requisito['estado'] === 'rechazado') {
                $porAprobar[] = Texto::de('aprobacion.total.rechazado', ['nombre' => $nombre]);
            } elseif ($requisito['estado'] === 'sin_subir') {
                $faltan[] = $nombre;
            }
        }

        $drones = $this->flota->dronesDe($proveedor->id, $operador->id);

        foreach ($drones as $dron) {
            $estado = EstadoAprobacion::from($dron->estado);

            if (! $this->admite($estado)) {
                $noSeTocan[] = Texto::de('aprobacion.total.dron_en_estado', ['nombre' => $dron->nombre, 'estado' => self::nombreDe($estado)]);

                continue;
            }

            if ($estado !== EstadoAprobacion::Aprobado) {
                $porAprobar[] = self::conRechazo(Texto::de('aprobacion.total.dron', ['nombre' => $dron->nombre]), $estado);
            }

            $fotos = Texto::de('aprobacion.total.fotos_del_dron', ['nombre' => $dron->nombre]);

            if ($dron->fotosEnRevision > 0) {
                $porAprobar[] = $fotos;
            } elseif ($dron->faltanFotos() && $dron->fotosRechazadas > 0) {
                $porAprobar[] = Texto::de('aprobacion.total.rechazado', ['nombre' => $fotos]);
            } elseif ($dron->faltanFotos()) {
                $faltan[] = $fotos;
            }
        }

        if ($drones === []) {
            $faltan[] = Texto::de('aprobacion.total.sin_dron');
        }

        // Todo aprobado y aun así no puede ofertar: lo que falta es la marca de la oficina o el equipo.
        $hayDronAprobado = array_filter($drones, static fn ($dron): bool => $dron->estado === EstadoAprobacion::Aprobado->value) !== [];

        if ($porAprobar === [] && $hayDronAprobado && $this->flota->motivosDeNoAptitud($proveedor->id) !== []) {
            $porAprobar[] = Texto::de('aprobacion.total.equipo');
        }

        return new ResumenDeAprobacionTotal($porAprobar !== [], $porAprobar, $faltan, $noSeTocan);
    }

    /**
     * @param  string|null  $motivo  opcional; queda en el historial, no lo ve el operador.
     * @param  string|null  $huella  la del resumen que vio el administrador; si ya es otro, no se aprueba nada.
     * @return bool `false` si no quedaba nada por aprobar (repetir la acción no cambia nada).
     *
     * @throws AprobacionTotalImposible si la cuenta no lo admite o algo no puede quedar aprobado.
     */
    public function ejecutar(int $operadorId, int $actorUsuarioId, ?string $motivo = null, ?string $huella = null): bool
    {
        $motivo = trim((string) $motivo);

        return DB::transaction(function () use ($operadorId, $actorUsuarioId, $motivo, $huella): bool {
            $operador = Operador::query()->lockForUpdate()->findOrFail($operadorId);
            $proveedor = Proveedor::query()->lockForUpdate()->findOrFail($operador->proveedor_id);

            foreach ([$operador->estado, $proveedor->estado] as $estado) {
                if (! $this->admite($estado)) {
                    throw AprobacionTotalImposible::por(Texto::de('aprobacion.total.errores.estado', ['estado' => self::nombreDe($estado)]));
                }
            }

            $resumen = $this->resumen($operador);

            if (! $resumen->disponible) {
                return false;
            }

            if ($huella !== null && $huella !== $resumen->huella()) {
                throw AprobacionTotalImposible::cambio();
            }

            $this->documentos->aprobarEnRevision(self::OPERADOR, $operador->id, $actorUsuarioId);
            $this->documentos->aprobarRechazados(self::OPERADOR, $operador->id, $actorUsuarioId);

            try {
                if ($operador->estado !== EstadoAprobacion::Aprobado) {
                    $this->aprobacion->ejecutar(TipoSujetoProveedor::Operador, $operador->id, AccionAprobacion::Aprobar, $actorUsuarioId, motivoDeLaOficina: $motivo, aprobacionTotal: true);
                } else {
                    $this->completarCuentaAprobada($operador, $actorUsuarioId, $motivo);
                }

                // Al independiente ya lo sincronizó la línea anterior; esto es para la empresa y para el que quedó desparejo.
                if ($proveedor->refresh()->estado !== EstadoAprobacion::Aprobado) {
                    $this->aprobacion->ejecutar(TipoSujetoProveedor::Proveedor, $proveedor->id, AccionAprobacion::Aprobar, $actorUsuarioId, motivoDeLaOficina: $motivo, aprobacionTotal: true);
                }
            } catch (TransicionDeAprobacionInvalida|AprobacionPropia $excepcion) {
                throw AprobacionTotalImposible::por($excepcion->getMessage(), $excepcion);
            }

            $drones = $this->aprobacionDeFlota->aprobarTodo($operador->id, $actorUsuarioId, $motivo);

            $this->bitacora->ejecutar($actorUsuarioId, 'prv_operadores', $operador->id, AccionBitacora::Actualizado, [
                'evento' => 'aprobacion_total',
                'motivo' => $motivo ?: null,
                'detalle' => implode(', ', $resumen->porAprobar),
                'faltaba' => implode(', ', $resumen->faltan) ?: null,
                'cuenta_registrada_por_quien_aprueba' => $operador->created_by === $actorUsuarioId ? 1 : 0,
                'drones_registrados_por_quien_aprueba' => implode(',', $drones['propios']) ?: null,
            ]);

            return true;
        });
    }

    /** @return list<string> */
    private function cuentas(Operador $operador, Proveedor $proveedor): array
    {
        $cuentas = [];
        $independiente = $proveedor->tipo === TipoProveedor::Independiente;

        // El independiente es una sola persona con dos filas (ADR 0096): basta con que una no esté aprobada.
        $estado = $independiente && $operador->estado === EstadoAprobacion::Aprobado ? $proveedor->estado : $operador->estado;

        if ($estado !== EstadoAprobacion::Aprobado) {
            $cuentas[] = self::conRechazo(Texto::de('aprobacion.total.cuenta'), $estado);
        }

        if (! $independiente && $proveedor->estado !== EstadoAprobacion::Aprobado) {
            $cuentas[] = self::conRechazo(Texto::de('aprobacion.total.empresa', ['nombre' => $proveedor->razon_social]), $proveedor->estado);
        }

        return $cuentas;
    }

    /** La cuenta ya estaba aprobada: si le faltan documentos, la marca de la oficina la habilita para ofertar (ADR 0062). */
    private function completarCuentaAprobada(Operador $operador, int $actorUsuarioId, string $motivo): void
    {
        if ($operador->verificada_por_oficina_en === null && $this->documentos->faltantes(self::OPERADOR, $operador->id) !== []) {
            $operador->forceFill([
                'verificada_por_oficina_en' => Carbon::now(),
                'verificada_por_oficina_por' => $actorUsuarioId,
                'verificada_por_oficina_motivo' => mb_substr($motivo, 0, 255) ?: null,
            ])->save();

            $this->recordatorio->alAprobar($operador);
        }

        event(new EstadoDeCuentaCambio($operador->usuario_id, EstadoDeCuentaCambio::APROBACION, $operador->estado->value, $operador->en_espera_desde !== null, $this->documentos->sinSubir(self::OPERADOR, $operador->id) === []));
    }

    private function admite(EstadoAprobacion $estado): bool
    {
        return $estado === EstadoAprobacion::Aprobado || TransicionesAprobacion::aprobableEnTotal($estado);
    }

    private static function conRechazo(string $nombre, EstadoAprobacion $estado): string
    {
        return $estado === EstadoAprobacion::Rechazado ? Texto::de('aprobacion.total.rechazado', ['nombre' => $nombre]) : $nombre;
    }

    private static function nombreDe(EstadoAprobacion $estado): string
    {
        return mb_strtolower(Texto::de('aprobacion.estado.'.$estado->value));
    }
}
