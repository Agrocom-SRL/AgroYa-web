<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionTotalImposible;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Flota\Aplicacion\MaquinaEstados\MaquinaEstadosFotoDeDron;
use App\Dominios\Flota\Contratos\AprobacionTotalDeFlota;
use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\FlotaDeLaCuenta;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Facades\DB;

/** Implementación de {@see AprobacionTotalDeFlota} (ADR 0103). */
final class AprobarTodaLaFlotaDelOperador implements AprobacionTotalDeFlota
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly DronesDelOperador $drones,
        private readonly FotosObligatorias $fotos,
        private readonly MaquinaEstadosFotoDeDron $fotosEstados,
        private readonly ResolverAprobacionDron $aprobacionDron,
        private readonly GarantizaEquipoDeIndependiente $garantizaEquipo,
        private readonly LecturaEquipos $equipos,
        private readonly FlotaDeLaCuenta $flota,
    ) {}

    public function aprobarTodo(int $operadorId, int $actorUsuarioId, ?string $motivo): array
    {
        return DB::transaction(function () use ($operadorId, $actorUsuarioId, $motivo): array {
            $operador = $this->proveedores->operador($operadorId);
            $proveedor = $operador === null ? null : $this->proveedores->proveedor($operador->proveedorId);

            if ($operador === null || $proveedor === null) {
                return ['aprobados' => [], 'propios' => []];
            }

            $drones = $this->drones->consulta($proveedor->id, $operadorId)
                ->whereIn('estado', [EstadoAprobacion::Pendiente->value, EstadoAprobacion::Rechazado->value, EstadoAprobacion::Aprobado->value])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($drones->isEmpty()) {
                return ['aprobados' => [], 'propios' => []];
            }

            $aprobados = [];
            $propios = [];

            foreach ($drones as $dron) {
                $this->fotosEstados->aprobarEnRevision($dron->id, $actorUsuarioId);

                if (! $this->fotos->completas($dron->id)) {
                    $this->fotosEstados->aprobarRechazadas($dron->id, $actorUsuarioId);
                }

                if ($dron->estado === EstadoAprobacion::Aprobado) {
                    continue;
                }

                try {
                    $this->aprobacionDron->ejecutar($dron->id, AccionAprobacion::Aprobar, $actorUsuarioId, motivoInterno: $motivo, aprobacionTotal: true);
                } catch (TransicionDeAprobacionInvalida $excepcion) {
                    throw AprobacionTotalImposible::por(trim("{$dron->marca} {$dron->modelo}").': '.$excepcion->getMessage(), $excepcion);
                }

                $aprobados[] = $dron->id;

                if ($dron->created_by === $actorUsuarioId) {
                    $propios[] = $dron->id;
                }
            }

            foreach ($drones as $dron) {
                if ($this->tieneEquipoApto($proveedor->id, $operadorId)) {
                    break;
                }

                $this->garantizaEquipo->vincular($proveedor, $operador, $dron->id, $actorUsuarioId);
            }

            if (! $this->tieneEquipoApto($proveedor->id, $operadorId)) {
                $motivos = $this->flota->motivosDeNoAptitud($proveedor->id) ?: ['sin_equipo'];

                throw AprobacionTotalImposible::por(implode(' ', array_map(
                    static fn (string $codigo): string => Texto::de("flota.aptitud.panel.{$codigo}"),
                    $motivos,
                )));
            }

            return ['aprobados' => $aprobados, 'propios' => $propios];
        });
    }

    private function tieneEquipoApto(int $proveedorId, int $operadorId): bool
    {
        return array_filter(
            $this->equipos->aptosDe($proveedorId),
            static fn (DatosEquipoApto $equipo): bool => $equipo->operadorId === $operadorId,
        ) !== [];
    }
}
