<?php

namespace App\Dominios\Flota\Infraestructura\Console;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Aplicacion\GarantizaEquipoDeIndependiente;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Console\Command;

/**
 * `php artisan agroya:equipos-de-independientes [--simular]`: repara los datos
 * de antes del ADR 0101 — un proveedor con un dron `pendiente` o `aprobado`
 * que se quedó sin su equipo automático (ese operador, con ese dron). Con
 * una única cuenta operador vigente (el `independiente`, pero también una
 * empresa o Agrocom con un solo operador; decisión del dueño del 2026-12-21:
 * es la cuenta operador la que manda, sin importar `tipo`) no hay ambigüedad.
 * Con más de una, el dron se empareja con quien lo registró
 * (`flo_drones.created_by`, enmienda del 2026-12-21: un operador puede
 * tener más de un dron); sin esa huella no se toca: queda para decidirlo a
 * mano, igual que antes de este comando.
 * Idempotente: correrlo de nuevo sobre proveedores ya reparados, o sobre
 * altas nuevas (que ya lo arman solas), no hace nada.
 *
 * `--simular` solo informa qué armaría, sin escribir nada.
 */
final class EquiposDeIndependientesCommand extends Command
{
    protected $signature = 'agroya:equipos-de-independientes {--simular : Solo informa lo que armaría, sin escribir nada}';

    protected $description = 'Arma el equipo automático de cada operador con un dron pendiente o aprobado que todavía no lo tiene (ADR 0101)';

    public function handle(LecturaProveedores $proveedores, GarantizaEquipoDeIndependiente $garantizaEquipo): int
    {
        $simular = (bool) $this->option('simular');

        $drones = Dron::query()
            ->whereIn('estado', [EstadoAprobacion::Pendiente->value, EstadoAprobacion::Aprobado->value])
            ->orderBy('id')
            ->get();

        /** @var array<int, DatosProveedor|null> $proveedoresVistos */
        $proveedoresVistos = [];
        $armados = 0;
        $pendientesDeDecision = 0;

        foreach ($drones as $dron) {
            $proveedorId = $dron->operador_proveedor_id;
            $proveedor = $proveedoresVistos[$proveedorId] ??= $proveedores->proveedor($proveedorId);
            $proveedoresVistos[$proveedorId] = $proveedor;

            if ($proveedor === null || $garantizaEquipo->operadorPara($proveedor->id, $dron->id) === null) {
                continue;
            }

            $yaVinculado = Equipo::query()
                ->where('dron_id', $dron->id)
                ->whereNull('vigente_hasta')
                ->exists();

            if ($yaVinculado) {
                continue;
            }

            if ($simular) {
                $this->line("Armaría el equipo de «{$proveedor->razonSocial}» (proveedor #{$proveedor->id}) con el dron #{$dron->id}.");
                $armados++;

                continue;
            }

            $garantizaEquipo->ejecutar($proveedor, $dron->id, $proveedor->usuarioTitularId);

            $quedoVinculado = Equipo::query()
                ->where('dron_id', $dron->id)
                ->whereNull('vigente_hasta')
                ->exists();

            if ($quedoVinculado) {
                $this->info("Equipo armado para «{$proveedor->razonSocial}» (proveedor #{$proveedor->id}), dron #{$dron->id}.");
                $armados++;
            } else {
                $this->warn("No se armó el equipo de «{$proveedor->razonSocial}» (proveedor #{$proveedor->id}), dron #{$dron->id}: su operador ya está en otro equipo abierto, queda para decidir a mano.");
                $pendientesDeDecision++;
            }
        }

        if ($simular) {
            $this->info("Simulación: {$armados} equipo(s) por armar.");
        } else {
            $this->info("Reparación: {$armados} equipo(s) armado(s), {$pendientesDeDecision} sin armar por decidir a mano.");
        }

        return self::SUCCESS;
    }
}
