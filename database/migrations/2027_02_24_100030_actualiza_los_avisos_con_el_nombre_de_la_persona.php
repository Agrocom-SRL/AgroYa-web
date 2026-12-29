<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los avisos guardados que nombran a un cliente o a un proveedor pasan a su nombre actual (ADR 0115). Se decide por la
 * clase de aviso, la clave conocida de sus parámetros y el registro del que habla; nunca se busca un texto. No toca
 * frases ya armadas ni texto libre (`motivo`), correos ni trabajos en cola, ni la caché. Repetible. Sin `down()`.
 */
return new class extends Migration
{
    private const SUJETO = ['sujeto_aprobado', 'sujeto_rehabilitado', 'sujeto_rechazado', 'sujeto_suspendido', 'sujeto_dado_de_baja', 'sujeto_reenviado'];

    public function up(): void
    {
        foreach (['ntf_notificaciones', 'sol_clientes', 'prv_proveedores', 'prv_operadores'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                return;
            }
        }

        DB::table('ntf_notificaciones')
            ->whereIn('tipo', [...self::SUJETO, 'cliente_registrado', 'proveedor_registrado', 'documentos_por_revisar', 'dron_por_revisar', 'cambio_de_datos_solicitado', 'ticket_reabierto', 'oferta_recibida', 'solicitud_adjudicada', 'calificacion_reportada'])
            ->select(['id', 'tipo', 'clave_evento', 'parametros', 'recurso_tipo', 'recurso_id'])
            ->chunkById(500, function ($filas): void {
                DB::transaction(function () use ($filas): void {
                    foreach ($filas as $fila) {
                        $parametros = json_decode((string) $fila->parametros, true);
                        $clave = in_array($fila->tipo, ['oferta_recibida', 'solicitud_adjudicada', 'calificacion_reportada'], true) ? 'proveedor' : 'nombre';

                        if (! is_array($parametros) || ! is_string($parametros[$clave] ?? null)) {
                            continue;
                        }

                        $nombre = $this->nombreDe($fila);

                        if ($nombre === null || $nombre === '' || $nombre === $parametros[$clave]) {
                            continue;
                        }

                        $parametros[$clave] = $nombre;
                        DB::table('ntf_notificaciones')->where('id', $fila->id)->update(['parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE)]);
                    }
                });
            });
    }

    public function down(): void {}

    /** El nombre vigente de aquel de quien habla el aviso, o null si no es un cliente ni un proveedor. */
    private function nombreDe(object $aviso): ?string
    {
        $referencia = (int) (explode(':', (string) $aviso->clave_evento)[1] ?? 0);

        return match (true) {
            $aviso->tipo === 'oferta_recibida' => $this->proveedor($this->columna('neg_ofertas', $referencia, 'proveedor_id')),
            $aviso->tipo === 'solicitud_adjudicada' => $this->proveedor($this->columna('sol_solicitudes_servicio', $referencia, 'proveedor_id')),
            $aviso->tipo === 'calificacion_reportada' => $this->proveedor($this->columna('cal_calificaciones', $referencia, 'proveedor_id')),
            $aviso->tipo === 'cambio_de_datos_solicitado' => $this->cuentaConFicha($this->columna('sec_solicitudes_cambio_datos', (int) $aviso->recurso_id, 'usuario_id')),
            $aviso->tipo === 'ticket_reabierto' => $this->cuentaConFicha($this->columna('sop_tickets', (int) $aviso->recurso_id, 'usuario_id')),
            $aviso->tipo === 'dron_por_revisar' => $this->cuentaConFicha($this->titularDe($this->columna('flo_drones', (int) $aviso->recurso_id, 'operador_proveedor_id'))),
            $aviso->recurso_tipo === 'cliente' => DB::table('sol_clientes')->where('id', $aviso->recurso_id)->value('nombre'),
            $aviso->recurso_tipo === 'proveedor' => $this->proveedor((int) $aviso->recurso_id),
            default => null,
        };
    }

    private function columna(string $tabla, int $id, string $columna): ?int
    {
        $valor = Schema::hasTable($tabla) ? DB::table($tabla)->where('id', $id)->value($columna) : null;

        return $valor === null ? null : (int) $valor;
    }

    private function titularDe(?int $proveedorId): ?int
    {
        return $proveedorId === null ? null : $this->columna('prv_proveedores', $proveedorId, 'usuario_titular_id');
    }

    /** El nombre de la cuenta, solo si es la de un cliente o la de un proveedor. */
    private function cuentaConFicha(?int $usuarioId): ?string
    {
        if ($usuarioId === null) {
            return null;
        }

        $tieneFicha = DB::table('sol_clientes')->where('usuario_id', $usuarioId)->exists()
            || DB::table('prv_proveedores')->where('usuario_titular_id', $usuarioId)->where('tipo', '!=', 'propio')->exists();

        return $tieneFicha ? DB::table('sec_usuarios')->where('id', $usuarioId)->value('name') : null;
    }

    /** `propio` no se toca. En un `tercero`, el nombre de quien opera y nunca el de la persona titular. */
    private function proveedor(?int $id): ?string
    {
        $proveedor = $id === null ? null : DB::table('prv_proveedores')->where('id', $id)->first(['tipo', 'nombre', 'usuario_titular_id']);

        if ($proveedor === null || $proveedor->tipo === 'propio') {
            return null;
        }

        if ($proveedor->tipo !== 'tercero') {
            return $proveedor->nombre;
        }

        $cuentas = DB::table('prv_operadores')->where('proveedor_id', $id)->whereNull('deleted_at')->orderBy('id')->pluck('usuario_id');
        $cuentaId = $cuentas->first(fn ($usuarioId): bool => $usuarioId !== $proveedor->usuario_titular_id) ?? $cuentas->first();

        // Titular que es su único operador: es quien atiende, y la ficha ya lleva el nombre de su persona.
        if ($cuentaId !== null && $cuentaId === $proveedor->usuario_titular_id) {
            return $proveedor->nombre;
        }

        return $cuentaId === null ? null : DB::table('sec_usuarios')->where('id', $cuentaId)->value('name');
    }
};
