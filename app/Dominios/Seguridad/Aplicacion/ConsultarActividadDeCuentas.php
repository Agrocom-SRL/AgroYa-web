<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\ActividadDeCuentas;
use App\Dominios\Seguridad\Dominio\EstadoDeEliminacion;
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

    public function idsSinIndicador(): array
    {
        $eliminadas = DB::table('sec_usuarios')->whereNotNull('deleted_at')->pluck('id')
            ->merge(DB::table('sec_eliminaciones')->where('estado', EstadoDeEliminacion::Ejecutada->value)->pluck('usuario_id'));

        $revision = DB::table('sec_cuentas_revision')
            ->join('sec_usuarios', 'sec_usuarios.email', '=', 'sec_cuentas_revision.correo')
            ->whereNull('sec_cuentas_revision.deleted_at')
            ->pluck('sec_usuarios.id');

        return $eliminadas->merge($revision)->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }
}
