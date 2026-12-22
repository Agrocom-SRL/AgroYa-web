<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decisión del dueño (2026-12-22): «solo hay cuentas cliente u operador»; ningún documento de identidad se
 * guarda ya con sujeto `proveedor`, para ningún tipo de proveedor. Las dos migraciones anteriores
 * (`..._migra_documentos_de_proveedor_independiente_a_operador` y `..._migra_documentos_de_proveedor_tercero_propio_a_operador`)
 * solo movían el documento cuando YA existía un operador equivalente del titular (independiente siempre; un
 * `tercero`/`propio` solo si el titular era también uno de sus propios operadores). Esta migración cierra el
 * caso que quedaba: un titular (de cualquier `tipo`) que todavía no tenía su propia fila en `prv_operadores`.
 *
 * Primero **garantiza** que todo `prv_proveedores.usuario_titular_id` tenga su fila de operador (la misma
 * persona, nunca otro sujeto) — igual que ya la crea siempre el registro público y el alta del panel (ambos
 * fuerzan `tipo=independiente` desde el ADR 0101); se crea `pendiente`, igual que {@see
 * \App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion::registrarOperador()}. Un
 * titular que YA es operador de este u otro proveedor (`prv_operadores_usuario_id_activo_unique`, invariante
 * vigente: un usuario tiene a lo sumo una fila activa) no recibe una segunda fila. Lo creado queda registrado en
 * `respaldo_prv_operadores_de_titular` para que `down()` lo retire (nadie pudo haber confiado todavía en
 * una fila que esta misma migración acaba de crear).
 *
 * Con el operador ya garantizado para cada titular, mueve cualquier `ver_documentos` que siga con
 * `sujeto_tipo='proveedor'` hacia `sujeto_tipo='operador'` del operador de esa misma cuenta, con las mismas
 * reglas de conflicto (a lo sumo una versión vigente y una en revisión por tipo y página; la más nueva gana) y
 * el mismo respaldo (`respaldo_ver_documentos_sujeto`, ya creada por la primera de las dos migraciones) que esas
 * migraciones anteriores — invariante 7 y 15 de `CLAUDE.md`: nunca se pisa un documento validado, y nada se
 * borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prv_proveedores') || ! Schema::hasTable('prv_operadores') || ! Schema::hasTable('ver_documentos')) {
            // Todavía no corrió el esquema de Proveedores o la F-B (renombre a `ver_documentos`): nada que hacer.
            return;
        }

        $this->garantizarOperadorDeCadaTitular();

        if (Schema::hasTable('respaldo_ver_documentos_sujeto')) {
            $this->migrarDocumentosRestantes();
        }
    }

    private function garantizarOperadorDeCadaTitular(): void
    {
        if (! Schema::hasTable('respaldo_prv_operadores_de_titular')) {
            Schema::create('respaldo_prv_operadores_de_titular', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('operador_id');
                $table->unsignedBigInteger('proveedor_id');
                $table->dateTime('creado_en');
                $table->unique(['operador_id'], 'respaldo_prv_operadores_de_titular_operador_id_unique');
            });
        }

        $ahora = now();

        /** @var Collection<int, object{proveedor_id: int, usuario_titular_id: int}> $sinOperador */
        $sinOperador = DB::table('prv_proveedores as p')
            ->whereNotNull('p.usuario_titular_id')
            ->whereNull('p.deleted_at')
            ->whereNotExists(function ($consulta): void {
                // El titular ya es operador — de este proveedor o de cualquier otro: a lo sumo una fila activa
                // por usuario (`prv_operadores_usuario_id_activo_unique`), así que no se le crea una segunda.
                $consulta->select(DB::raw(1))
                    ->from('prv_operadores as o')
                    ->whereColumn('o.usuario_id', 'p.usuario_titular_id')
                    ->whereNull('o.deleted_at');
            })
            ->select('p.id as proveedor_id', 'p.usuario_titular_id')
            ->get();

        foreach ($sinOperador as $fila) {
            $operadorId = DB::table('prv_operadores')->insertGetId([
                'proveedor_id' => $fila->proveedor_id,
                'usuario_id' => $fila->usuario_titular_id,
                'estado' => 'pendiente',
                'disponibilidad' => 'disponible',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            DB::table('respaldo_prv_operadores_de_titular')->insert([
                'operador_id' => $operadorId,
                'proveedor_id' => $fila->proveedor_id,
                'creado_en' => $ahora,
            ]);
        }
    }

    private function migrarDocumentosRestantes(): void
    {
        $ahora = now();

        /** @var Collection<int, int> $operadorPorProveedor proveedor_id => operador_id del titular, para cualquier tipo. */
        $operadorPorProveedor = DB::table('prv_operadores as o')
            ->join('prv_proveedores as p', 'p.id', '=', 'o.proveedor_id')
            ->whereColumn('o.usuario_id', 'p.usuario_titular_id')
            ->whereNull('o.deleted_at')
            ->orderBy('o.id')
            ->pluck('o.id', 'o.proveedor_id');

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
     * Revierte primero los documentos que esta migración movió (comparte `respaldo_ver_documentos_sujeto` con
     * las dos migraciones anteriores: aplicar sus filas no pisa las de ellas, cada una referencia su propio
     * `documento_id` con el valor exacto que tenía antes de ESTA migración) y después retira, uno por uno, solo
     * los operadores que esta migración creó (`respaldo_prv_operadores_de_titular`): si alguno ya tiene
     * documentos, drones o equipos propios (nacidos después de esta migración), el `RESTRICT` de la base lo
     * frena — señal de que no conviene borrarlo a ciegas, y el resto del rollback ya se aplicó igual.
     */
    public function down(): void
    {
        if (Schema::hasTable('respaldo_ver_documentos_sujeto') && Schema::hasTable('ver_documentos')) {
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

        if (Schema::hasTable('respaldo_prv_operadores_de_titular')) {
            if (Schema::hasTable('prv_operadores')) {
                DB::table('respaldo_prv_operadores_de_titular')->orderByDesc('id')->each(static function (object $fila): void {
                    DB::table('prv_operadores')->where('id', $fila->operador_id)->delete();
                });
            }

            Schema::dropIfExists('respaldo_prv_operadores_de_titular');
        }
    }
};
