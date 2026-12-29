<?php

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lo que las eliminaciones ya ejecutadas dejaron sin borrar (ADR 0047, punto 6): nombre, documento y empresa de las fichas,
 * el contacto de las verificaciones, el nombre en los avisos y el vínculo con una persona que sigue con su otra cuenta. Todo
 * por id y repetible. Son datos personales que no debían quedar: no pasan a `respaldo_*` y `down()` no los devuelve.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = static fn (Collection $valores): array => $valores->map(static fn ($id): int => (int) $id)->values()->all();
        $usuarios = $ids(DB::table('sec_eliminaciones')->where('estado', 'ejecutada')->pluck('usuario_id'));
        $avisos = app(RedaccionDeAvisos::class);
        $bitacora = app(RedactarBitacora::class);

        $proveedores = $ids(DB::table('prv_proveedores')->whereIn('usuario_titular_id', $usuarios)->pluck('id'));
        DB::table('prv_proveedores')->whereIn('id', $proveedores)->update(['nombres' => null, 'apellidos' => null, 'empresa' => null, 'documento_identidad' => null]);
        $bitacora->registros('prv_proveedores', $proveedores, ['nombres', 'apellidos', 'empresa', 'documento_identidad']);

        $clientes = $ids(DB::table('sol_clientes')->whereIn('usuario_id', $usuarios)->pluck('id'));
        DB::table('sol_clientes')->whereIn('id', $clientes)->update(['empresa' => null]);
        $bitacora->registros('sol_clientes', $clientes, ['empresa']);

        // Las ya limpiadas (dadas de baja) conservaban el correo.
        DB::table('sec_verificaciones_telefono')->whereIn('usuario_id', $usuarios)->orWhereNotNull('deleted_at')->update(['correo' => null, 'telefono' => null]);

        $avisos->delRecurso('cliente', $clientes);
        $avisos->delRecurso('proveedor', $proveedores);
        $avisos->delRecurso('operador', $ids(DB::table('prv_operadores')->whereIn('usuario_id', $usuarios)->pluck('id')));
        $avisos->delRecurso('dron', $ids(DB::table('flo_drones')->whereIn('dueno_proveedor_id', $proveedores)->pluck('id')));
        $avisos->delRecurso('ticket', $ids(DB::table('sop_tickets')->whereIn('usuario_id', $usuarios)->pluck('id')));
        $ofertas = DB::table('neg_ofertas')->whereIn('proveedor_id', $proveedores)->get(['id', 'solicitud_id', 'estado']);
        $avisos->deOfertas($ids($ofertas->pluck('id')));
        $avisos->delProveedorAdjudicado($ids($ofertas->where('estado', 'aceptada')->pluck('solicitud_id')));

        $cambios = $ids(DB::table('sec_solicitudes_cambio_datos')->whereIn('usuario_id', $usuarios)->pluck('id'));
        DB::table('sec_solicitudes_cambio_datos')->whereIn('id', $cambios)->update(['datos_anteriores' => '[]', 'datos_propuestos' => '[]']);
        $avisos->delRecurso('solicitud_cambio_datos', $cambios);
        $bitacora->registros('sec_solicitudes_cambio_datos', $cambios, ['datos_anteriores', 'datos_propuestos', 'motivo', 'motivo_rechazo']);

        foreach (DB::table('sec_usuarios')->whereIn('id', $usuarios)->whereNotNull('persona_id')->get(['id', 'persona_id']) as $cuenta) {
            if (DB::table('sec_usuarios')->where('persona_id', $cuenta->persona_id)->whereNull('deleted_at')->whereNotIn('id', $usuarios)->exists()) {
                DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['persona_id' => null, 'persona_datos_difieren' => false]);
            }
        }
    }

    public function down(): void {}
};
