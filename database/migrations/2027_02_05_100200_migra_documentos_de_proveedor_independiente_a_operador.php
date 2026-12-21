<?php

use App\Dominios\Verificacion\Aplicacion\MaquinaEstados\MaquinaEstadosDocumento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0101, punto 1: los documentos de identidad de un proveedor independiente dejan de vivir bajo el sujeto
 * `proveedor` (su propio proveedor; mismo titular, ADR 0028, `TipoProveedor::titularEsOperador()`) y pasan a
 * `operador` (su fila en `prv_operadores`) — la misma persona, nunca otro sujeto. `tercero` y `propio` quedan
 * fuera: el ADR todavía no lo decide para ellos (ver «Qué queda para después» del ADR 0101).
 *
 * Si el operador ya tenía documentos propios bajo `operador` (el panel, desde la ficha de Operadores, puede
 * subirlos así) y chocan con lo que se mueve desde `proveedor` — más de una versión vigente (`aprobado`) o más
 * de una esperando revisión (`en_revision`) del mismo tipo y página — se queda la más nueva y la otra pasa a
 * `archivado` o `anulado` según corresponda: nunca dos vigentes a la vez (invariante 7 de CLAUDE.md, mismas
 * transiciones que {@see MaquinaEstadosDocumento}). No hay
 * `UPDATE` sobre un documento ya validado salvo este cambio de sujeto y, cuando choca, el paso a historia que
 * esta migración documenta y justifica.
 *
 * `respaldo_ver_documentos_sujeto` guarda, de cada documento que esta migración toca, el valor exacto que tenía
 * antes de tocarlo — sujeto y estado — (invariante 15 de CLAUDE.md): `down()` lo deja tal como estaba, aplicando
 * los respaldos del más nuevo al más viejo (un documento puede quedar respaldado dos veces: una por el cambio
 * de sujeto y otra por perder un conflicto).
 *
 * El archivo (`archivo_ref`, ADR 0026) no se mueve: la ruta por sujeto que ya tenía sigue siendo válida, no
 * depende de esta migración.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('respaldo_ver_documentos_sujeto')) {
            // Ya corrió: las pruebas pueden levantar el esquema más de una vez.
            return;
        }

        Schema::create('respaldo_ver_documentos_sujeto', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('documento_id');
            $table->string('sujeto_tipo_anterior', 12);
            $table->unsignedBigInteger('sujeto_id_anterior');
            $table->string('estado_anterior', 12);
            $table->unsignedBigInteger('anulado_por_anterior')->nullable();
            $table->dateTime('anulado_en_anterior')->nullable();
            $table->dateTime('archivado_en_anterior')->nullable();
            $table->dateTime('respaldado_en');
            $table->index(['documento_id'], 'respaldo_ver_documentos_sujeto_documento_id_index');
        });

        if (! Schema::hasTable('ver_documentos') || ! Schema::hasTable('prv_operadores') || ! Schema::hasTable('prv_proveedores')) {
            // Todavía no corrió la F-B (renombre a `ver_documentos`) o el esquema de Proveedores: nada que migrar.
            return;
        }

        /** @var Collection<int, int> $operadorPorProveedor proveedor_id => operador_id, solo independientes. */
        $operadorPorProveedor = DB::table('prv_operadores')
            ->join('prv_proveedores', 'prv_proveedores.id', '=', 'prv_operadores.proveedor_id')
            ->where('prv_proveedores.tipo', 'independiente')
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

    public function down(): void
    {
        if (! Schema::hasTable('respaldo_ver_documentos_sujeto')) {
            return;
        }

        if (Schema::hasTable('ver_documentos')) {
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

        Schema::dropIfExists('respaldo_ver_documentos_sujeto');
    }
};
