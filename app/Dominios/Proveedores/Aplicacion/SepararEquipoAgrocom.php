<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Flota\Contratos\TrasladoDeFlota;
use App\Dominios\Negociacion\Contratos\OfertasAbiertasDeEquipos;
use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\DatosCuenta;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Solicitudes\Contratos\TrabajosAbiertosDeEquipos;
use Illuminate\Support\Facades\DB;

/**
 * Separa a los operadores que comparten la cuenta interna `propio` (ADR 0119): cada uno pasa a su proveedor `independiente` del
 * equipo Agrocom, con su mismo `operador_id`, sus documentos y sus drones. No mueve al titular de la cuenta interna ni a quien
 * tiene una oferta vigente o un trabajo sin cerrar. Repetible: el que ya se separó no vuelve a aparecer.
 *
 * @phpstan-type Fila array{operador_id: int, nombre: string, motivo: ?string, solicitudes: list<int>, drones: list<string>}
 */
final class SepararEquipoAgrocom
{
    public function __construct(
        private readonly LecturaCuentas $cuentas,
        private readonly RegistroCuentas $registro,
        private readonly MaquinaEstadosAprobacion $estados,
        private readonly TrasladoDeFlota $flota,
        private readonly OfertasAbiertasDeEquipos $ofertas,
        private readonly TrabajosAbiertosDeEquipos $trabajos,
    ) {}

    /** @return list<Fila> una por operador de la cuenta interna; `motivo` es `null` si se separa (o se separaría). */
    public function ejecutar(bool $aplicar): array
    {
        $propio = Proveedor::query()->where('tipo', TipoProveedor::Propio->value)->first();

        if ($propio === null) {
            return [];
        }

        $operadores = Operador::query()->where('proveedor_id', $propio->id)->orderBy('id')->get();
        $cuentas = $this->cuentas->porIds($operadores->pluck('usuario_id')->all());
        $filas = [];

        foreach ($operadores as $operador) {
            $filas[] = DB::transaction(fn (): array => $this->separar($propio, $operador, $cuentas[$operador->usuario_id] ?? null, $aplicar));
        }

        return $filas;
    }

    /** @return Fila */
    private function separar(Proveedor $propio, Operador $operador, ?DatosCuenta $cuenta, bool $aplicar): array
    {
        $equipos = $this->flota->equiposDelOperador($operador->id);
        $conTrabajo = $this->trabajos->solicitudesDe($equipos);
        $conOferta = $this->ofertas->solicitudesDe($equipos);

        $motivo = match (true) {
            $operador->usuario_id === $propio->usuario_titular_id => 'titular',
            $cuenta === null || $cuenta->tipoCuenta !== TipoCuenta::Proveedor => 'cuenta',
            Proveedor::query()->where('usuario_titular_id', $operador->usuario_id)->exists() => 'ya_titular',
            $conTrabajo !== [] => 'trabajo_abierto',
            $conOferta !== [] => 'oferta_abierta',
            default => null,
        };

        $drones = $motivo === null ? $this->flota->dronesDe($operador->id, $operador->usuario_id, $propio->id) : [];

        if ($motivo === null && $aplicar) {
            $nuevo = $this->estados->registrarProveedorDeOperador($operador, [
                'usuario_titular_id' => $operador->usuario_id,
                'tipo' => TipoProveedor::Independiente,
                'es_de_agrocom' => true,
                'nombre' => $cuenta->nombre,
                'telefono' => $cuenta->telefono,
                'disponibilidad' => $operador->disponibilidad ?? Disponibilidad::Disponible,
                'created_by' => $operador->usuario_id,
                'updated_by' => $operador->usuario_id,
            ]);

            $this->registro->agregarRol($operador->usuario_id, 'proveedor');
            $this->registro->agregarRol($operador->usuario_id, 'operador');
            $operador->proveedor_id = $nuevo->id;
            $operador->save();
            $this->flota->trasladar($operador->id, $operador->usuario_id, $propio->id, $nuevo->id);
        }

        return [
            'operador_id' => $operador->id,
            'nombre' => $cuenta->nombre ?? "#{$operador->usuario_id}",
            'motivo' => $motivo,
            'solicitudes' => match ($motivo) {
                'trabajo_abierto' => $conTrabajo,
                'oferta_abierta' => $conOferta,
                default => [],
            },
            'drones' => array_values($drones),
        ];
    }
}
