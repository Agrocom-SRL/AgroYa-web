<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Medios\ArchivoDeMedio;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Http\ItemDeRevisionDeMedio;
use Illuminate\Support\Carbon;

/**
 * Las fotos de un dron como ítems de la cuadrícula de revisión del panel. Se puede aprobar lo que no está
 * aprobado y rechazar lo que está «en revisión» (misma regla que `GestionarFotosDeDron`). Las fotos no tienen
 * descarga propia: el modal las muestra y nada más.
 */
final class ItemsDeRevisionDeFotos
{
    /**
     * Las fotos no tienen tipo (ADR 0091): cada una se rotula por su orden, «Foto 1», «Foto 2»…
     *
     * @param  list<object{id: int, estado: string, motivo: ?string, archivo: string, created_at: mixed}>  $fotos
     * @return list<array<string, mixed>>
     */
    public static function de(array $fotos, bool $puedeRevisar): array
    {
        return array_map(static function (object $foto, int $indice) use ($puedeRevisar): array {
            $titulo = __('flota.fotos.titulo', ['numero' => $indice + 1]);
            $medio = ArchivoDeMedio::de(
                ruta: $foto->archivo,
                disco: null,
                nombreVisible: $titulo,
                mime: null,
                peso: null,
                url: static fn (VarianteDeMedio $variante): string => $variante === VarianteDeMedio::Original
                    ? route('panel.cuentas.drones.foto', ['foto' => $foto->id], false)
                    : route('panel.cuentas.drones.foto', ['foto' => $foto->id, 'variante' => $variante->value], false),
            );

            return (new ItemDeRevisionDeMedio(
                clave: 'f'.$foto->id,
                titulo: $titulo,
                estado: $foto->estado,
                estadoEtiqueta: __('flota.fotos.estado.'.$foto->estado),
                tono: match ($foto->estado) {
                    'aprobada' => 'success',
                    'rechazada' => 'danger',
                    default => 'warning',
                },
                medio: $medio->aArray(),
                pendiente: $foto->estado === 'en_revision',
                puedeAprobar: $puedeRevisar && $foto->estado !== 'aprobada',
                puedeRechazar: $puedeRevisar && $foto->estado === 'en_revision',
                urlRevisar: route('panel.cuentas.drones.foto-revisar', ['foto' => $foto->id], false),
                fecha: $foto->created_at === null ? null : Carbon::parse($foto->created_at)->format('d/m/Y'),
                motivo: $foto->motivo,
            ))->aArray();
        }, $fotos, array_keys($fotos));
    }
}
