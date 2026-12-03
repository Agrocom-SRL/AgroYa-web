<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Renombra el rol «piloto» a «operador» en el esquema y en los catálogos (marca AgroYa).
 *
 * - Tabla `prv_pilotos` → `prv_operadores`, con su secuencia, llave primaria, índices y llaves foráneas.
 * - Columnas `piloto_id` (flo_equipos, ope_sesiones) y `registrado_por_piloto_id` (prv_auxiliares).
 * - Valores `piloto` de los CHECK de tipo de sujeto, recurso y rol operativo (y los datos que los usan).
 * - Catálogos: el rol de app `piloto` pasa a `operador`, los permisos `proveedores.piloto.*` a
 *   `proveedores.operador.*` y la entrada del menú del panel.
 * - El rol de PANEL `operador` (personal de Agrocom) se elimina con sus asignaciones y permisos: el panel
 *   siembra solo `administrador`. Es el único paso que no se revierte con datos: `down()` recrea el rol
 *   vacío, sin cuentas ni permisos.
 *
 * Tolera esquemas parciales (las pruebas levantan solo las tablas que necesitan) y es idempotente.
 * `flo_drones.operador_proveedor_id` no cambia: es el proveedor que pone a trabajar el dron.
 */
return new class extends Migration
{
    private const TABLAS = ['prv_pilotos' => 'prv_operadores'];

    /** @var array<string, array<string, string>> tabla (nombre nuevo) → columna vieja => nueva */
    private const COLUMNAS = [
        'flo_equipos' => ['piloto_id' => 'operador_id'],
        'ope_sesiones' => ['piloto_id' => 'operador_id'],
        'prv_auxiliares' => ['registrado_por_piloto_id' => 'registrado_por_operador_id'],
    ];

    /** Nombres de índices (viejo => nuevo) por su nombre ya renombrada la tabla. */
    private const INDICES = [
        'ope_sesiones_piloto_id_index' => 'ope_sesiones_operador_id_index',
        'prv_pilotos_proveedor_estado_index' => 'prv_operadores_proveedor_estado_index',
        'prv_pilotos_usuario_unico' => 'prv_operadores_usuario_unico',
        'flo_equipos_piloto_abierto_unico' => 'flo_equipos_operador_abierto_unico',
        'prv_auxiliares_registrado_por_piloto_idx' => 'prv_auxiliares_registrado_por_operador_idx',
    ];

    /** @var array<string, array<string, string>> tabla (nombre nuevo) → constraint viejo => nuevo (solo PostgreSQL) */
    private const CONSTRAINTS = [
        'prv_operadores' => [
            'prv_pilotos_pkey' => 'prv_operadores_pkey',
            'prv_pilotos_aprobado_por_foreign' => 'prv_operadores_aprobado_por_foreign',
            'prv_pilotos_disponibilidad_chk' => 'prv_operadores_disponibilidad_chk',
            'prv_pilotos_disponibilidad_por_fk' => 'prv_operadores_disponibilidad_por_fk',
            'prv_pilotos_estado_chk' => 'prv_operadores_estado_chk',
            'prv_pilotos_proveedor_id_foreign' => 'prv_operadores_proveedor_id_foreign',
            'prv_pilotos_usuario_id_foreign' => 'prv_operadores_usuario_id_foreign',
        ],
        'flo_equipos' => ['flo_equipos_piloto_id_foreign' => 'flo_equipos_operador_id_foreign'],
        'ope_sesiones' => ['ope_sesiones_piloto_id_foreign' => 'ope_sesiones_operador_id_foreign'],
        'prv_auxiliares' => ['prv_auxiliares_registrado_por_piloto_id_foreign' => 'prv_auxiliares_registrado_por_operador_id_foreign'],
    ];

    /** CHECK cuyo valor permitido cambia (solo PostgreSQL): nombre → tabla. */
    private const CHECKS_DE_VALORES = [
        'per_personas_rol_chk' => 'per_personas',
        'ope_sesiones_motivo_cierre_chk' => 'ope_sesiones',
        'per_equipo_integrantes_rol_chk' => 'per_equipo_integrantes',
        'prv_documentos_sujeto_tipo_chk' => 'prv_documentos',
        'prv_historial_estados_sujeto_chk' => 'prv_historial_estados',
        'cal_calificaciones_sujeto_chk' => 'cal_calificaciones',
        'ntf_notificaciones_recurso_tipo_chk' => 'ntf_notificaciones',
    ];

    public function up(): void
    {
        $this->quitarRolDePanelOperador();
        $this->renombrarEsquema('piloto', 'operador', false);
        $this->renombrarCatalogos('piloto', 'operador');
    }

    public function down(): void
    {
        $this->renombrarCatalogos('operador', 'piloto');
        $this->renombrarEsquema('operador', 'piloto', true);
        $this->recrearRolDePanelOperador();
    }

    // --- Esquema ---------------------------------------------------------------------------

    private function renombrarEsquema(string $de, string $a, bool $inverso): void
    {
        $pg = DB::getDriverName() === 'pgsql';
        $tablas = $inverso ? array_flip(self::TABLAS) : self::TABLAS;
        $indicesSqlite = $pg ? [] : $this->soltarIndicesEnSqlite($de);

        if (! $pg) {
            // Las vistas que apuntan a tablas que una prueba no levantó no deben impedir el renombrado.
            DB::statement('PRAGMA legacy_alter_table = ON');
        }

        if ($pg) {
            $this->soltarChecksDeValores();
        }

        foreach (self::COLUMNAS as $tabla => $columnas) {
            foreach ($columnas as $viejo => $nuevo) {
                [$origen, $destino] = $inverso ? [$nuevo, $viejo] : [$viejo, $nuevo];

                if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $origen) && ! Schema::hasColumn($tabla, $destino)) {
                    Schema::table($tabla, fn ($t) => $t->renameColumn($origen, $destino));
                }
            }
        }

        foreach ($tablas as $viejo => $nuevo) {
            if (Schema::hasTable($viejo) && ! Schema::hasTable($nuevo)) {
                Schema::rename($viejo, $nuevo);

                if ($pg) {
                    DB::statement("ALTER SEQUENCE IF EXISTS {$viejo}_id_seq RENAME TO {$nuevo}_id_seq");
                }
            }
        }

        if ($pg) {
            foreach (self::CONSTRAINTS as $tabla => $nombres) {
                $tablaActual = $inverso ? (array_flip(self::TABLAS)[$tabla] ?? $tabla) : $tabla;

                foreach ($nombres as $viejo => $nuevo) {
                    [$origen, $destino] = $inverso ? [$nuevo, $viejo] : [$viejo, $nuevo];

                    if ($this->existeConstraint($tablaActual, $origen)) {
                        DB::statement("ALTER TABLE {$tablaActual} RENAME CONSTRAINT {$origen} TO {$destino}");
                    }
                }
            }

            foreach (self::INDICES as $viejo => $nuevo) {
                [$origen, $destino] = $inverso ? [$nuevo, $viejo] : [$viejo, $nuevo];
                DB::statement("ALTER INDEX IF EXISTS {$origen} RENAME TO {$destino}");
            }

            $this->restaurarChecksDeValores($de, $a);
        } else {
            DB::statement('PRAGMA legacy_alter_table = OFF');
            $this->recrearIndicesEnSqlite($indicesSqlite, $de, $a);
        }
    }

    /**
     * SQLite no renombra índices: se sueltan antes de renombrar y se recrean con los nombres nuevos.
     *
     * @return list<string> el SQL de cada índice y vista soltados
     */
    private function soltarIndicesEnSqlite(string $de): array
    {
        $sqls = [];

        foreach (DB::select("select name, sql from sqlite_master where type = 'index' and sql is not null and (name like ? or sql like ?)", ["%{$de}%", "%{$de}%"]) as $indice) {
            DB::statement('DROP INDEX "'.$indice->name.'"');
            $sqls[] = $indice->sql;
        }

        // Una vista que apunta a una tabla que la prueba no levantó impide renombrar columnas: se suelta y se recrea.
        foreach (DB::select("select name, sql from sqlite_master where type = 'view'") as $vista) {
            DB::statement('DROP VIEW "'.$vista->name.'"');
            $sqls[] = $vista->sql;
        }

        return $sqls;
    }

    /** @param  list<string>  $sqls */
    private function recrearIndicesEnSqlite(array $sqls, string $de, string $a): void
    {
        $plural = $a === 'operador' ? 'es' : 's';

        foreach ($sqls as $sql) {
            try {
                DB::statement(str_replace([$de.'s', $de], [$a.$plural, $a], $sql));
            } catch (QueryException $excepcion) {
                if (! str_contains($excepcion->getMessage(), 'already exists')) {
                    throw $excepcion;
                }
            }
        }
    }

    private function existeConstraint(string $tabla, string $nombre): bool
    {
        return DB::selectOne('select 1 as existe from pg_constraint where conrelid = ?::regclass and conname = ?', [$tabla, $nombre]) !== null;
    }

    /** @var array<string, array{tabla: string, def: string}> */
    private array $checks = [];

    private function soltarChecksDeValores(): void
    {
        $this->checks = [];

        foreach (self::CHECKS_DE_VALORES as $nombre => $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }

            $fila = DB::selectOne('select pg_get_constraintdef(oid) as def from pg_constraint where conrelid = ?::regclass and conname = ?', [$tabla, $nombre]);

            if ($fila !== null) {
                $this->checks[$nombre] = ['tabla' => $tabla, 'def' => $fila->def];
                DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT {$nombre}");
            }
        }
    }

    private function restaurarChecksDeValores(string $de, string $a): void
    {
        foreach ($this->checks as $nombre => ['tabla' => $tabla, 'def' => $def]) {
            if (preg_match('/\((\w+)\)::text = ANY/', $def, $columna) === 1) {
                DB::statement("UPDATE {$tabla} SET {$columna[1]} = REPLACE({$columna[1]}, '{$de}', '{$a}') WHERE {$columna[1]} LIKE '%{$de}%'");
            }

            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$nombre} ".str_replace($de, $a, $def));
        }

        $this->checks = [];
    }

    // --- Catálogos y datos -----------------------------------------------------------------

    private function renombrarCatalogos(string $de, string $a): void
    {
        $palabras = $a === 'operador'
            ? ['pilotos' => 'operadores', 'Pilotos' => 'Operadores', 'piloto' => 'operador', 'Piloto' => 'Operador']
            : ['operadores' => 'pilotos', 'Operadores' => 'Pilotos', 'operador' => 'piloto', 'Operador' => 'Piloto'];

        $reemplazar = function (string $columna) use ($palabras): string {
            $expresion = $columna;

            foreach ($palabras as $viejo => $nuevo) {
                $expresion = "REPLACE({$expresion}, '{$viejo}', '{$nuevo}')";
            }

            return $expresion;
        };

        if (Schema::hasTable('sec_role')) {
            DB::table('sec_role')->where('name', $de)->update([
                'name' => $a,
                'description' => DB::raw($reemplazar('description')),
            ]);
        }

        if (Schema::hasTable('sec_permission')) {
            DB::table('sec_permission')->where('code', 'like', "%.{$de}.%")->update(['code' => DB::raw("REPLACE(code, '.{$de}.', '.{$a}.')")]);
            DB::table('sec_permission')->where('description', 'like', "%{$de}%")->update(['description' => DB::raw($reemplazar('description'))]);
        }

        if (Schema::hasTable('sec_menu')) {
            DB::table('sec_menu')->where('label', 'like', "%{$de}%")->update(['label' => DB::raw($reemplazar('label'))]);
            DB::table('sec_menu')->where('ruta', 'like', "%{$de}%")->update(['ruta' => DB::raw($reemplazar('ruta'))]);
        }

        if (Schema::hasTable('plt_bitacoras')) {
            DB::table('plt_bitacoras')->where('tabla', 'like', "%{$de}%")->update(['tabla' => DB::raw($reemplazar('tabla'))]);
        }

        if (Schema::hasTable('sec_aceptaciones') && Schema::hasColumn('sec_aceptaciones', 'app')) {
            DB::table('sec_aceptaciones')->where('app', $de)->update(['app' => $a]);
        }

        // Tablas que no pasan por los CHECK de PostgreSQL (SQLite de las pruebas): mismos valores.
        if (DB::getDriverName() !== 'pgsql') {
            foreach (['prv_documentos' => 'sujeto_tipo', 'prv_historial_estados' => 'sujeto_tipo', 'cal_calificaciones' => 'sujeto_tipo', 'ntf_notificaciones' => 'recurso_tipo'] as $tabla => $columna) {
                if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna)) {
                    DB::table($tabla)->where($columna, $de)->update([$columna => $a]);
                }
            }
        }
    }

    // --- Rol de panel «operador» -----------------------------------------------------------

    private function quitarRolDePanelOperador(): void
    {
        if (! Schema::hasTable('sec_role') || ! Schema::hasColumn('sec_role', 'ambito')) {
            return;
        }

        $ids = DB::table('sec_role')->where('name', 'operador')->where('ambito', 'panel')->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        foreach (['sec_user_role' => 'id_role', 'sec_role_permission' => 'id_role'] as $tabla => $columna) {
            if (Schema::hasTable($tabla)) {
                DB::table($tabla)->whereIn($columna, $ids)->delete();
            }
        }

        DB::table('sec_role')->whereIn('id', $ids)->delete();
    }

    private function recrearRolDePanelOperador(): void
    {
        if (! Schema::hasTable('sec_role') || ! Schema::hasColumn('sec_role', 'ambito') || DB::table('sec_role')->where('name', 'operador')->exists()) {
            return;
        }

        DB::table('sec_role')->insert([
            'name' => 'operador',
            'description' => 'Operador del panel: ve y hace lo que el administrador marca en la matriz de este rol.',
            'ambito' => 'panel',
            'state' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
