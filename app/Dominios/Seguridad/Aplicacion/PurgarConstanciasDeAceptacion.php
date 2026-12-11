<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RegistrarEventoDeBitacora;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Seguridad\Dominio\EstadoDeEliminacion;
use Illuminate\Support\Facades\DB;

/**
 * La tarea diaria que borra la constancia de aceptación de los términos y la privacidad (y la fecha de la declaración de
 * mayoría de edad) de una cuenta eliminada cuando
 * pasan `retencion.aceptaciones_meses` (36) desde que se ejecutó la eliminación (ADR 0047, punto 6). Hasta entonces se
 * conserva, sin el dispositivo, como prueba de lo que la persona aceptó. Borrado físico: es un dato de una cuenta que ya no
 * existe (excepción del invariante 8). Deja un evento por cuenta, sin contenido. Idempotente.
 */
final class PurgarConstanciasDeAceptacion
{
    public function __construct(private readonly RegistrarEventoDeBitacora $bitacora) {}

    /** @return int cuentas cuya constancia se borró */
    public function ejecutar(): int
    {
        $limite = now()->subMonths(max(1, (int) config('retencion.aceptaciones_meses', 36)));

        $cuentas = DB::table('sec_eliminaciones')
            ->where('estado', EstadoDeEliminacion::Ejecutada->value)
            ->where('ejecutada_en', '<=', $limite)
            ->whereExists(static function ($consulta): void {
                $consulta->select(DB::raw(1))->from('sec_aceptaciones')->whereColumn('sec_aceptaciones.usuario_id', 'sec_eliminaciones.usuario_id');
            })
            ->distinct()
            ->pluck('usuario_id');

        foreach ($cuentas as $usuarioId) {
            DB::transaction(function () use ($usuarioId): void {
                $borradas = DB::table('sec_aceptaciones')->where('usuario_id', $usuarioId)->delete();
                // La declaración de mayoría de edad es parte de la misma constancia y vence con ella.
                DB::table('sec_usuarios')->where('id', $usuarioId)->update(['mayoria_declarada_en' => null]);

                $this->bitacora->ejecutar(null, 'sec_usuarios', (int) $usuarioId, AccionBitacora::Eliminado, [
                    'purga' => 'constancias_de_aceptacion',
                    'motivo' => 'retencion_vencida',
                    'filas' => $borradas,
                ]);
            });
        }

        return $cuentas->count();
    }
}
