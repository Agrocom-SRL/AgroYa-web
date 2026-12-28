<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Aplicacion\DronesDelOperador;
use App\Dominios\Flota\Aplicacion\DronPrincipal;
use App\Dominios\Flota\Contratos\DatosDronDeCuenta;
use App\Dominios\Flota\Contratos\FlotaDeLaCuenta;
use App\Dominios\Flota\Dominio\AptitudDeEquipo;
use App\Dominios\Flota\Dominio\MotivoNoApto;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Implementación Eloquent de {@see FlotaDeLaCuenta}. */
final class FlotaDeLaCuentaEloquent implements FlotaDeLaCuenta
{
    public function __construct(
        private readonly DronesDelOperador $drones,
        private readonly DronPrincipal $principal,
        private readonly LecturaProveedores $proveedores,
        private readonly VerificacionDocumental $documentos,
    ) {}

    public function dronesDe(int $proveedorId, ?int $operadorId = null): array
    {
        $drones = $this->drones->consulta($proveedorId, $operadorId)->where('estado', '!=', EstadoAprobacion::Baja->value)->orderBy('id')->get();

        if ($drones->isEmpty()) {
            return [];
        }

        $fotos = DB::table('flo_dron_fotos')
            ->whereIn('dron_id', $drones->modelKeys())
            ->whereNull('deleted_at')
            ->get(['dron_id', 'estado'])
            ->groupBy('dron_id');
        $principal = $operadorId === null ? $this->principal->delTitular($proveedorId) : $this->principal->delOperador($operadorId);

        return array_values($drones->map(static function (Dron $dron) use ($fotos, $principal): DatosDronDeCuenta {
            $suyas = $fotos->get($dron->id) ?? new Collection;

            return new DatosDronDeCuenta(
                $dron->id,
                trim("{$dron->marca} {$dron->modelo}"),
                $dron->estado->value,
                $suyas->whereIn('estado', ['en_revision', 'aprobada'])->count(),
                $suyas->where('estado', 'en_revision')->count(),
                $suyas->where('estado', 'rechazada')->count(),
                $dron->id === $principal,
            );
        })->all());
    }

    public function motivosDeNoAptitud(int $proveedorId, ?int $equipoId = null): array
    {
        $proveedor = $this->proveedores->proveedor($proveedorId);

        if ($proveedor === null) {
            return [MotivoNoApto::ProveedorNoAprobado->value];
        }

        $drones = Dron::query()
            ->where(static fn (Builder $consulta) => $consulta->where('dueno_proveedor_id', $proveedorId)->orWhere('operador_proveedor_id', $proveedorId))
            ->where('estado', '!=', EstadoAprobacion::Baja->value)
            ->get(['id', 'estado']);

        if ($drones->isEmpty()) {
            return $this->codigos([...$this->motivosDeLaCuenta($proveedor), MotivoNoApto::SinDron]);
        }

        $hoy = (new DateTimeImmutable('today'))->format('Y-m-d');
        $equipos = Equipo::query()->with('dron')->where('proveedor_id', $proveedorId)
            ->when($equipoId !== null, static fn (Builder $consulta) => $consulta->whereKey($equipoId))
            ->orderBy('id')->get();
        $vigentes = $equipos->filter(static fn (Equipo $equipo): bool => $equipo->vigencia()->estaVigenteEl($hoy));

        // Los equipos cerrados son historia: explican algo solo si no hay ninguno vigente.
        $motivos = ($vigentes->isEmpty() ? $equipos : $vigentes)
            ->map(fn (Equipo $equipo): array => $this->motivosDelEquipo($equipo, $proveedor, $hoy))
            ->sortBy(static fn (array $lista): int => count($lista))
            ->first();

        if ($motivos !== null) {
            return $this->codigos($motivos);
        }

        return $this->codigos([
            ...$this->motivosDeLaCuenta($proveedor),
            ...($drones->contains(static fn (Dron $dron): bool => $dron->estado === EstadoAprobacion::Aprobado) ? [] : [MotivoNoApto::DronNoAprobado]),
            MotivoNoApto::SinEquipo,
        ]);
    }

    /** @return list<MotivoNoApto> */
    private function motivosDelEquipo(Equipo $equipo, DatosProveedor $proveedor, string $hoy): array
    {
        $operador = $this->proveedores->operador($equipo->operador_id);

        if ($operador === null) {
            return [MotivoNoApto::OperadorNoAprobado];
        }

        return AptitudDeEquipo::motivosDeNoAptitud(
            $proveedor->estado,
            $operador->estado,
            $equipo->dron->estado->value,
            $operador->verificadaPorOficina || $this->documentos->faltantes('operador', $operador->id) === [],
            $equipo->vigencia(),
            $hoy,
        );
    }

    /** @return list<MotivoNoApto> */
    private function motivosDeLaCuenta(DatosProveedor $proveedor): array
    {
        $hayOperadorAprobado = array_filter(
            $this->proveedores->operadoresDe($proveedor->id),
            static fn (DatosOperador $operador): bool => $operador->estado === 'aprobado',
        ) !== [];

        return [
            ...($proveedor->estaAprobado() ? [] : [MotivoNoApto::ProveedorNoAprobado]),
            ...($hayOperadorAprobado ? [] : [MotivoNoApto::OperadorNoAprobado]),
        ];
    }

    /**
     * @param  list<MotivoNoApto>  $motivos
     * @return list<string>
     */
    private function codigos(array $motivos): array
    {
        return array_map(static fn (MotivoNoApto $motivo): string => $motivo->value, $motivos);
    }
}
