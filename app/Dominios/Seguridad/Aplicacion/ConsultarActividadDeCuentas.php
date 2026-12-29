<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\ActividadDeCuentas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ConsultarActividadDeCuentas implements ActividadDeCuentas
{
    public function de(int $usuarioId): ?array
    {
        $fila = DB::table('sec_usuarios')->where('id', $usuarioId)->first(['ultima_actividad_en', 'created_at']);

        if ($fila === null) {
            return null;
        }

        return [
            'ultima' => $fila->ultima_actividad_en === null ? null : Carbon::parse($fila->ultima_actividad_en),
            'creada' => Carbon::parse($fila->created_at ?? Carbon::now()),
        ];
    }

    public function idsDeRevision(): array
    {
        return DB::table('sec_cuentas_revision')
            ->join('sec_usuarios', 'sec_usuarios.email', '=', 'sec_cuentas_revision.correo')
            ->whereNull('sec_cuentas_revision.deleted_at')
            ->pluck('sec_usuarios.id')
            ->map(fn ($id): int => (int) $id)
            ->values()->all();
    }
}
