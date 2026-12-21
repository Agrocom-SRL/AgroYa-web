<?php

use App\Dominios\Verificacion\Aplicacion\MaquinaEstados\MaquinaEstadosDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0101, punto 1 (extendido a `tercero` y `propio` por la enmienda del cierre del 2026-12-21): los documentos de
 * identidad de un proveedor `tercero` o `propio` que hoy viven bajo el sujeto `proveedor` pasan a `operador` cuando
 * el titular del proveedor (`usuario_titular_id`) es TAMBIÉN uno de sus propios operadores (`prv_operadores.usuario_id`
 * del mismo proveedor) — la misma persona, nunca otro sujeto. Esto solo pasa cuando el dueño de la cuenta que subió
 * el documento es, además, un operador de su empresa (p. ej. el titular opera su propio dron); si el titular no es
 * operador de su proveedor (el caso más común de un `tercero` con personal a cargo), no hay a quién mover el
 * documento sin inventar un reparto, y esta migración no toca esa fila (igual que el ADR dice para cualquier caso
 * sin forma unívoca).
 *
 * Mismo patrón que `2027_02_05_100200_migra_documentos_de_proveedor_independiente_a_operador`: si el operador
 * destino ya tenía sus propios documentos bajo `operador` y chocan con lo que se mueve desde `proveedor` — más de
 * una versión vigente (`aprobado`) o más de una esperando revisión (`en_revision`) del mismo tipo y página — se
 * queda la más nueva y la otra pasa a `archivado` o `anulado` según corresponda: nunca dos vigentes a la vez
 * (invariante 7 de CLAUDE.md, mismas transiciones que {@see MaquinaEstadosDocumento}).
 *
 * Reutiliza `respaldo_ver_documentos_sujeto` (ya creada por la migración del independiente, invariante 15 de
 * CLAUDE.md): guarda, de cada documento que esta migración toca, el valor exacto que tenía antes de tocarlo —
 * sujeto y estado — para que `down()` lo deje tal como estaba.
 *
 * El archivo (`archivo_ref`, ADR 0026) no se mueve: la ruta por sujeto que ya tenía sigue siendo válida.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('respaldo_ver_documentos_sujeto') || ! Schema::hasTable('ver_documentos') || ! Schema::hasTable('prv_operadores') || ! Schema::hasTable('prv_proveedores')) {
            // Todavía no corrió la migración que crea el respaldo, la F-B (renombre a `ver_documentos`) o el
            // esquema de Proveedores: nada que migrar.
            return;
        }

        /** @var Collection<int, int> $operadorPorProveedor proveedor_id => operador_id, solo tercero/propio donde el titular es su propio operador. */
        $operadorPorProveedor = DB::table('prv_operadores')
            ->join('prv_proveedores', 'prv_proveedores.id', '=', 'prv_operadores.proveedor_id')
            ->whereIn('prv_proveedores.tipo', ['tercero', 'propio'])
            ->whereColumn('prv_operadores.usuario_id', 'prv_proveedores.usuario_titular_id')
            ->orderBy('prv_operadores.id')
            ->pluck('prv_operadores.id', 'prv_operadores.proveedor_id');

        $ahora = now();

        foreach ($operadorPorProveedor as $proveedorId => $operadorId) {
            $this->migrarPersona((int) $proveedorId, (int) $operadorId, $ahora);
        }
    }

    private function migrarPersona(int $proveedorId, int $operadorId, Carbon $ahora): void
    {
        $moviendo = DB::table('ver_documentos')->where('sujeto_tipo', 'proveedor')->where('sujeto_id', $proveedorId)->get();

        if ($moviendo->isEmpty()) {
            return;
        }

        $existente = DB::table('ver_documentos')->where('sujeto_tipo', 'operador')->where('sujeto_id', $operadorId)->get();

        // El conflicto se decide sobre el conjunto fusionado: lo que ya estaba como `operador` más lo que se
        // está por mover desde `proveedor`, como si siempre hubieran convivido bajo el mismo sujeto.
        $perdedores = $this->perdedoresPorConflicto($moviendo->merge($existente));

        foreach ($moviendo as $fila) {
            $this->respaldarYActualizar($fila, 'operador', $operadorId, $perdedores[$fila->id] ?? $fila->estado, $ahora);
        }

        foreach ($existente as $fila) {
            if (isset($perdedores[$fila->id])) {
                $this->respaldarYActualizar($fila, $fila->sujeto_tipo, $fila->sujeto_id, $perdedores[$fila->id], $ahora);
            }
        }
    }

    /**
     * Entre los documentos del mismo tipo y página que van a convivir bajo el mismo operador, cuál queda vigente
     * (el más nuevo, por `revisado_en` y luego por `id`) y cuál pierde: a lo sumo un `aprobado` y a lo sumo un
     * `en_revision` a la vez, igual que exige siempre `CargarDocumento::ejecutar()`.
     *
     * @param  Collection<int, stdClass>  $filas
     * @return array<int, string> documento_id => el estado que le toca a quien pierde el conflicto.
     */
    private function perdedoresPorConflicto(Collection $filas): array
    {
        $perdedores = [];

        foreach ($filas->groupBy(static fn (object $fila): string => $fila->tipo.'|'.$fila->pagina) as $grupo) {
            $aprobados = $grupo->where('estado', 'aprobado')->sortByDesc(static fn (object $fila): array => [(string) $fila->revisado_en, $fila->id])->values();

            foreach ($aprobados->slice(1) as $viejo) {
                $perdedores[$viejo->id] = 'archivado';
            }

            $enRevision = $grupo->where('estado', 'en_revision')->sortByDesc(static fn (object $fila): int => $fila->id)->values();

            foreach ($enRevision->slice(1) as $viejo) {
                $perdedores[$viejo->id] = 'anulado';
            }
        }

        return $perdedores;
    }

    private function respaldarYActualizar(object $fila, string $sujetoTipoNuevo, int $sujetoIdNuevo, string $estadoNuevo, Carbon $ahora): void
    {
        DB::table('respaldo_ver_documentos_sujeto')->insert([
            'documento_id' => $fila->id,
            'sujeto_tipo_anterior' => $fila->sujeto_tipo,
            'sujeto_id_anterior' => $fila->sujeto_id,
            'estado_anterior' => $fila->estado,
            'anulado_por_anterior' => $fila->anulado_por,
            'anulado_en_anterior' => $fila->anulado_en,
            'archivado_en_anterior' => $fila->archivado_en,
            'respaldado_en' => $ahora,
        ]);

        $cambios = [
            'sujeto_tipo' => $sujetoTipoNuevo,
            'sujeto_id' => $sujetoIdNuevo,
            'estado' => $estadoNuevo,
            'updated_at' => $ahora,
        ];

        if ($estadoNuevo === 'archivado' && $fila->estado !== 'archivado') {
            $cambios['archivado_en'] = $ahora;
        }

        if ($estadoNuevo === 'anulado' && $fila->estado !== 'anulado') {
            $cambios['anulado_en'] = $ahora;
        }

        DB::table('ver_documentos')->where('id', $fila->id)->update($cambios);
    }

    /**
     * `respaldo_ver_documentos_sujeto` es compartida con la migración del independiente (no distingue cuál de las
     * dos escribió cada fila), así que `down()` aplica TODOS los respaldos pendientes, del más nuevo al más viejo
     * — exactamente lo mismo que hace esa migración — y deja la tabla de respaldo para que la borre ella (es quien
     * la crea en su `up()`; dentro de un mismo rollback, Laravel baja esta migración primero por ser la más nueva,
     * así que el `DROP` de la otra es siempre la última palabra). Aplicar un respaldo dos veces es inofensivo:
     * vuelve a dejar la misma fila con los mismos valores `_anterior`.
     */
    public function down(): void
    {
        if (! Schema::hasTable('respaldo_ver_documentos_sujeto') || ! Schema::hasTable('ver_documentos')) {
            return;
        }

        DB::table('respaldo_ver_documentos_sujeto')->orderByDesc('id')->each(static function (object $fila): void {
            DB::table('ver_documentos')->where('id', $fila->documento_id)->update([
                'sujeto_tipo' => $fila->sujeto_tipo_anterior,
                'sujeto_id' => $fila->sujeto_id_anterior,
                'estado' => $fila->estado_anterior,
                'anulado_por' => $fila->anulado_por_anterior,
                'anulado_en' => $fila->anulado_en_anterior,
                'archivado_en' => $fila->archivado_en_anterior,
            ]);
        });
    }
};
