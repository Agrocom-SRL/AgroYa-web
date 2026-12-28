<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Dominio\AptitudDeEquipo;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use DateTimeImmutable;

/**
 * Calcula qué equipos de un proveedor pueden recibir ofertas hoy. Los estados
 * de proveedor y operador salen del contrato de `Proveedores`; los
 * documentos se verifican en vivo (no solo por el estado), de modo que un
 * documento que venció esta madrugada deja al equipo fuera antes de que corra el
 * proceso diario que suspende.
 */
final class LecturaEquiposEloquent implements LecturaEquipos
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly VerificacionDocumental $documentos,
    ) {}

    public function aptosDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
    {
        $hoy ??= new DateTimeImmutable('today');
        $fecha = $hoy->format('Y-m-d');

        $proveedor = $this->proveedores->proveedor($proveedorId);

        if ($proveedor === null || ! $proveedor->estaAprobado()) {
            return [];
        }

        $aptos = [];

        $equipos = Equipo::query()
            ->with('dron')
            ->where('proveedor_id', $proveedorId)
            ->whereDate('vigente_desde', '<=', $fecha)
            ->where(fn ($consulta) => $consulta->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha))
            ->orderBy('id')
            ->get();

        foreach ($equipos as $equipo) {
            $operador = $this->proveedores->operador($equipo->operador_id);

            if ($operador === null) {
                continue;
            }

            // La verificación por la oficina habilita al operador para operar, igual que al cliente
            // (ADR 0062, enmienda 2026-12-21): un operador sin documentos completos igual cuenta como
            // documentado si la oficina ya comprobó su identidad en persona.
            $documentosCompletos = $this->documentos->faltantes('operador', $operador->id) === [] || $operador->verificadaPorOficina;

            $apto = AptitudDeEquipo::esApto(
                $proveedor->estado,
                $operador->estado,
                $equipo->dron->estado->value,
                $documentosCompletos,
                $equipo->vigencia(),
                $fecha,
            );

            if ($apto) {
                $aptos[] = new DatosEquipoApto(
                    $equipo->id,
                    $proveedorId,
                    $equipo->operador_id,
                    $equipo->dron_id,
                    $equipo->dron->capacidad_tanque_l,
                );
            }
        }

        return $aptos;
    }

    public function equiposDeCuenta(int $usuarioId, bool $soloVigentes = true, ?DateTimeImmutable $hoy = null): array
    {
        $registros = $this->proveedores->registrosDeCuenta($usuarioId);

        if ($registros['operadores'] === []) {
            return [];
        }

        $fecha = ($hoy ?? new DateTimeImmutable('today'))->format('Y-m-d');

        // Un equipo retirado el mismo día en que nació (ADR 0103 y 0105) también pudo ejecutar un trabajo.
        return array_map('intval', ($soloVigentes ? Equipo::query() : Equipo::withTrashed())
            ->whereIn('operador_id', $registros['operadores'])
            ->when($soloVigentes, fn ($consulta) => $consulta
                ->whereDate('vigente_desde', '<=', $fecha)
                ->where(fn ($vigencia) => $vigencia->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha)))
            ->orderBy('id')
            ->pluck('id')
            ->all());
    }

    public function vigentesDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
    {
        $fecha = ($hoy ?? new DateTimeImmutable('today'))->format('Y-m-d');

        return array_map('intval', Equipo::query()
            ->where('proveedor_id', $proveedorId)
            ->whereDate('vigente_desde', '<=', $fecha)
            ->where(fn ($consulta) => $consulta->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha))
            ->orderBy('id')
            ->pluck('id')
            ->all());
    }

    public function tieneEquipoApto(int $proveedorId, ?DateTimeImmutable $hoy = null): bool
    {
        return $this->aptosDe($proveedorId, $hoy) !== [];
    }
}
