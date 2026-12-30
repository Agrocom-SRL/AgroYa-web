<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Las cuentas anteriores (ADR 0111) se rellenan con la fecha más reciente que quede: uso de una sesión o de un aparato
 * con push, una solicitud, una oferta (la de su proveedor, si es el titular) o un mensaje. Sin ninguna quedan en `null`
 * («nunca hizo nada»). Es una aproximación: las sesiones ya borradas no dejan rastro.
 */
return new class extends Migration
{
    public function up(): void
    {
        $fuentes = [
            DB::table('sec_tokens_dispositivo')->selectRaw('usuario_id, MAX(last_used_at) as fecha')->groupBy('usuario_id'),
            DB::table('ntf_dispositivos')->selectRaw('usuario_id, MAX(ultimo_uso_en) as fecha')->groupBy('usuario_id'),
            DB::table('sol_solicitudes_servicio as s')->join('sol_clientes as c', 'c.id', '=', 's.cliente_id')
                ->selectRaw('c.usuario_id as usuario_id, MAX(s.created_at) as fecha')->groupBy('c.usuario_id'),
            DB::table('neg_ofertas as o')->join('prv_proveedores as p', 'p.id', '=', 'o.proveedor_id')->where('o.autor', 'proveedor')
                ->selectRaw('p.usuario_titular_id as usuario_id, MAX(o.created_at) as fecha')->groupBy('p.usuario_titular_id'),
            DB::table('neg_mensajes')->selectRaw('autor_usuario_id as usuario_id, MAX(created_at) as fecha')->groupBy('autor_usuario_id'),
        ];

        $ultimas = [];
        foreach ($fuentes as $consulta) {
            foreach ($consulta->get() as $fila) {
                if ($fila->usuario_id !== null && $fila->fecha !== null && $fila->fecha > ($ultimas[$fila->usuario_id] ?? '')) {
                    $ultimas[$fila->usuario_id] = $fila->fecha;
                }
            }
        }

        foreach ($ultimas as $usuarioId => $fecha) {
            DB::table('sec_usuarios')->where('id', $usuarioId)->update(['ultima_actividad_en' => $fecha]);
        }
    }

    public function down(): void
    {
        // La columna la retira la migración anterior.
    }
};
