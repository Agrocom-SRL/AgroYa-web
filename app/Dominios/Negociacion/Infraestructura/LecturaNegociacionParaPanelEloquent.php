<?php

namespace App\Dominios\Negociacion\Infraestructura;

use App\Dominios\Negociacion\Aplicacion\LeerChatComoPersonal;
use App\Dominios\Negociacion\Contratos\LecturaNegociacionParaPanel;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;

/** @see LecturaNegociacionParaPanel */
final class LecturaNegociacionParaPanelEloquent implements LecturaNegociacionParaPanel
{
    public function __construct(private readonly LecturaProveedores $proveedores, private readonly LeerChatComoPersonal $chat) {}

    public function deLaSolicitud(int $solicitudId): array
    {
        $ofertas = Oferta::query()->where('solicitud_id', $solicitudId)->orderBy('proveedor_id')->orderBy('numero')->get();

        $negociaciones = $ofertas->groupBy('proveedor_id')->map(function ($delProveedor, $proveedorId): array {
            return [
                'proveedor_id' => (int) $proveedorId,
                'proveedor' => $this->proveedores->proveedor((int) $proveedorId)->razonSocial ?? "#{$proveedorId}",
                'vigente' => $delProveedor->contains(fn (Oferta $oferta): bool => $oferta->estado === EstadoOferta::Vigente),
                'ofertas' => $delProveedor->map(fn (Oferta $oferta): array => [
                    'numero' => $oferta->numero,
                    'autor' => $oferta->autor,
                    'tipo' => $oferta->tipo,
                    'precio_ha' => (string) $oferta->precio_ha,
                    'monto_estimado' => (string) $oferta->monto_estimado,
                    'estado' => $oferta->estado->value,
                    'es_definitiva' => $oferta->es_definitiva,
                    'nota' => $oferta->nota,
                    'motivo' => $oferta->motivo,
                    'vence_en' => $oferta->vence_en,
                    'respondida_en' => $oferta->respondida_en,
                ])->values()->all(),
            ];
        })->values()->all();

        return ['negociaciones' => $negociaciones];
    }

    public function accesoAlChat(int $solicitudId): ?array
    {
        return $this->chat->acceso($solicitudId);
    }

    public function leerChat(int $solicitudId, int $lectorUsuarioId): ?array
    {
        return $this->chat->leer($solicitudId, $lectorUsuarioId);
    }
}
