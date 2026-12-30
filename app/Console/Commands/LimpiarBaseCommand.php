<?php

namespace App\Console\Commands;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vacía la base dejando solo lo que el panel necesita para seguir funcionando: el o los
 * administradores, los roles, los permisos, los menús, los catálogos, la configuración y los
 * datos de la empresa y del sitio público. Borra todo lo demás: cuentas de app, personas (salvo
 * las del admin, que no tiene), clientes, proveedores, operadores, drones, terrenos, solicitudes,
 * ofertas, mensajes, notificaciones, tokens, la bitácora de esos datos y sus archivos en disco —
 * y, por la misma regla, también el modelo operativo anterior (sesiones, trabajos, personal,
 * baterías, mezclas) que `docs/decisiones/0024-migraciones-consolidadas.md` y el invariante 15 de
 * CLAUDE.md dan por retirado «reconsolidando el esquema… y reconstruyendo beta».
 *
 *   docker compose exec app php artisan agroya:limpiar-base            # pide confirmación y borra
 *   docker compose exec app php artisan agroya:limpiar-base --simular  # solo lista, no toca nada
 *
 * **Excepción explícita y deliberada a dos invariantes de CLAUDE.md**, vigente solo porque beta
 * todavía no tiene datos reales (invariante 15, «el retiro del modelo anterior… se resuelve
 * reconsolidando el esquema y reconstruyendo beta»):
 *
 * - **Invariante 8 (soft delete).** Este comando hace `DELETE` físico de verdad, en un orden de
 *   borrado calculado a partir de las claves foráneas reales de la base (los hijos antes que los
 *   padres a los que apuntan, nunca desactivando `FOREIGN_KEY_CHECKS`) — no pasa por ningún modelo
 *   ni por `ModeloDominio::forceDelete()` (que sigue bloqueado para el resto del código).
 * - **Invariante 15 (nada se `DROP`ea; lo que deja de usarse va a `respaldo_*`).** No hay
 *   `respaldo_*` de lo que este comando borra: es justamente el reseteo de datos de prueba que esa
 *   excepción permite mientras no haya datos reales. El día que termine la excepción (primer
 *   usuario externo o primera solicitud real), este comando deja de tener sentido tal cual está.
 *
 * ## Qué tabla cae en cada lado, y por qué
 *
 * La lista de qué CONSERVAR es explícita y corta (`TABLAS_A_CONSERVAR`): identidad y catálogos del
 * panel, catálogos del marketplace, configuración y los datos de empresa/sitio público, más las
 * tablas de infraestructura de Laravel que no son datos de dominio (sesiones, caché, colas). Todo
 * lo que NO está en esa lista se borra — **el valor por defecto de una tabla nueva es «se borra»**,
 * no «se conserva». Se decidió así, y no al revés, porque los dos sentidos del error tienen un
 * costo muy distinto para ESTE comando en particular: olvidar sumar un catálogo nuevo a la lista lo
 * borra, pero `--simular` lo muestra antes de tocar nada y el catálogo se vuelve a sembrar con
 * `php artisan db:seed --class="Database\Seeders\Catalogo\CatalogoSeeder"` (todos sus seeders son
 * idempotentes y corren en producción); en cambio, si el valor por defecto fuera «se conserva», una
 * tabla de datos de prueba nueva que nadie se acuerde de sumar a una lista de borrado quedaría
 * contaminando la base «limpia» para siempre, sin ningún aviso — exactamente lo que este comando
 * existe para evitar. Las tablas de `TABLAS_FILTRADAS` son la excepción de grano fino, porque
 * mezclan filas de panel y de app y se filtran en vez de conservarse o borrarse enteras:
 * `sec_usuarios` por `tipo_cuenta`, y `sec_usuario_roles` y `sec_usuario_preferencias` por si el
 * `usuario_id` de la fila es de una cuenta de panel o de app (los roles
 * `cliente`/`proveedor`/`operador` son transitorios de la cuenta de app hasta la fase A5 —
 * `RegistroCuentasEloquent` —, y la app guarda ahí su tema y sus canales de aviso, ADR 0099).
 *
 * Una tabla que se conserva entera no puede tener una clave foránea que restrinja el borrado hacia
 * `sec_usuarios` ni hacia una tabla que se borra: el `DELETE` del padre fallaría. Si la tiene, va en
 * `TABLAS_FILTRADAS`. Todo el borrado corre en una transacción: si algo falla no se borra ninguna
 * fila, y los archivos del disco se eliminan solo después de confirmarla.
 *
 * El proveedor propio de Agrocom (`ProveedorPropioSeeder`) y las categorías de insumo
 * (`ope_categorias_insumo`, sembrada por `OperacionesCategoriasInsumoSeeder`) son catálogos
 * sembrados, no datos de prueba: el primero se recupera resembrando (es idempotente); el segundo
 * está en la lista de conservar directamente.
 */
final class LimpiarBaseCommand extends Command
{
    /**
     * Tablas que sobreviven. Todo lo que no esté acá (y no sea una vista) se borra por defecto.
     *
     * @var list<string>
     */
    private const array TABLAS_A_CONSERVAR = [
        // Infraestructura de Laravel: no son datos de dominio.
        'migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',

        // Seguridad: roles, permisos y menús del panel. Los roles y las preferencias de cada cuenta NO están
        // acá: van en `TABLAS_FILTRADAS`.
        'sec_roles', 'sec_permisos', 'sec_menus', 'sec_rol_permisos',

        // Empresa y sitio público (Organización › pestaña «Sitio público»).
        'sec_datos_empresa', 'sec_datos_sitio',

        // Términos, privacidad, eliminación de cuenta y ayuda (ADR 0099 punto 7): sus versiones se editan en el
        // panel y se corrigen por migración. Resembrar repone solo la primera, no la vigente.
        'leg_documentos', 'leg_versiones',

        // Correos y códigos de revisión de App Store y Google Play (ADR 0097): los carga la oficina a mano.
        'sec_cuentas_revision',

        // Catálogos sembrados en todo entorno (incluida producción) y configuración de la plataforma.
        'sol_departamentos', 'sol_provincias', 'sol_cultivos', 'ope_categorias_insumo',
        'plt_configuraciones', 'dis_versiones_apk',
    ];

    /**
     * Tablas que mezclan filas de panel y de app: solo se borran las de cuentas de app, incluidas las que tienen
     * borrado lógico. `columna` es la que apunta a la cuenta (`null` en la propia tabla de cuentas) y `etiqueta`,
     * la clave de idioma de su fila en el plan.
     *
     * @var array<string, array{columna: ?string, etiqueta: string}>
     */
    private const array TABLAS_FILTRADAS = [
        'sec_usuarios' => ['columna' => null, 'etiqueta' => 'ui.consola.limpiar_base.fila_usuarios_app'],
        'sec_usuario_roles' => ['columna' => 'usuario_id', 'etiqueta' => 'ui.consola.limpiar_base.fila_roles_app'],
        'sec_usuario_preferencias' => ['columna' => 'usuario_id', 'etiqueta' => 'ui.consola.limpiar_base.fila_preferencias_app'],
    ];

    /**
     * Columnas con una ruta de archivo en el disco, por tabla que se borra: se recolectan antes de
     * borrar las filas y se eliminan del disco después (`AlmacenDeMedios::borrar()`, idempotente).
     * `disco` es la clave de configuración que resuelve el disco, o `null` para el de medios por
     * defecto (`medios.disco`).
     *
     * @var array<string, array{columnas: list<string>, disco: ?string}>
     */
    private const array ARCHIVOS_POR_TABLA = [
        'prv_proveedores' => ['columnas' => ['foto_perfil'], 'disco' => null],
        'ver_documentos' => ['columnas' => ['archivo_ref'], 'disco' => 'proveedores.disco_documentos'],
        'flo_dron_fotos' => ['columnas' => ['archivo'], 'disco' => null],
        'sol_terreno_fotos' => ['columnas' => ['archivo'], 'disco' => null],
        'sol_solicitud_avances' => ['columnas' => ['archivo'], 'disco' => null],
        'neg_mensajes' => ['columnas' => ['archivo'], 'disco' => null],
        'ope_evidencias' => ['columnas' => ['archivo_url'], 'disco' => null],
    ];

    /** La columna de `sec_usuarios` con la foto de perfil, que se borra solo para las cuentas de app. */
    private const string COLUMNA_FOTO_USUARIO = 'foto_perfil_ref';

    protected $signature = 'agroya:limpiar-base {--simular : Solo lista qué tablas y cuántas filas se borrarían, sin tocar nada}';

    protected $description = 'Vacía la base dejando solo el panel, los roles, los catálogos, la configuración y los datos de empresa y del sitio público';

    public function handle(AlmacenDeMedios $almacen): int
    {
        $conexion = (string) config('database.default');
        $baseDatos = trim((string) config("database.connections.{$conexion}.database"));

        if ($baseDatos === '') {
            $this->error(__('ui.consola.limpiar_base.base_no_configurada', ['conexion' => $conexion]));

            return self::FAILURE;
        }

        $tablas = $this->tablasABorrar();
        $conteos = $this->conteos($tablas);
        $conteosDeApp = array_map(
            fn (string $tabla): int => $this->filasDeApp($tabla)->count(),
            array_combine(array_keys(self::TABLAS_FILTRADAS), array_keys(self::TABLAS_FILTRADAS)),
        );
        $usuariosPanel = DB::table('sec_usuarios')->where('tipo_cuenta', 'panel')->count();

        $this->mostrarPlan($baseDatos, $conteos, $conteosDeApp, $usuariosPanel);

        if ($this->option('simular')) {
            $this->line(__('ui.consola.limpiar_base.simulacion'));

            return self::SUCCESS;
        }

        if (! $this->input->isInteractive()) {
            $this->error(__('ui.consola.limpiar_base.requiere_interaccion'));

            return self::FAILURE;
        }

        $respuesta = trim((string) $this->ask(__('ui.consola.limpiar_base.confirmar', ['base' => $baseDatos])));

        if ($respuesta !== $baseDatos) {
            $this->error(__('ui.consola.limpiar_base.cancelado'));

            return self::FAILURE;
        }

        // Todo o nada: un corte a mitad no deja la base a medias. Los archivos no se pueden deshacer, así que se
        // borran del disco solo con la transacción ya confirmada.
        [$archivos, $totalFilas] = DB::transaction(fn (): array => [
            $this->archivosAEliminar($tablas),
            $this->borrar($tablas),
        ]);

        foreach ($archivos as [$ruta, $disco]) {
            $almacen->borrar($ruta, $disco);
        }

        $this->info(__('ui.consola.limpiar_base.resultado', [
            'filas' => $totalFilas,
            'tablas' => count($tablas) + count(self::TABLAS_FILTRADAS),
            'usuarios' => $conteosDeApp['sec_usuarios'],
            'panel' => $usuariosPanel,
        ]));

        if ($archivos !== []) {
            $this->info(__('ui.consola.limpiar_base.archivos_borrados', ['cantidad' => count($archivos)]));
        }

        $this->warn(__('ui.consola.limpiar_base.resembrar'));

        return self::SUCCESS;
    }

    /**
     * Las tablas de datos (no vistas) que no están en la lista de conservar ni en la de las que se
     * filtran por cuenta (`TABLAS_FILTRADAS`).
     *
     * @return list<string>
     */
    private function tablasABorrar(): array
    {
        $prefijo = DB::getTablePrefix();
        $todas = array_map(
            fn (string $fisico): string => $prefijo !== '' && str_starts_with($fisico, $prefijo) ? substr($fisico, strlen($prefijo)) : $fisico,
            Schema::getTableListing(null, false),
        );

        return array_values(array_diff($todas, self::TABLAS_A_CONSERVAR, array_keys(self::TABLAS_FILTRADAS)));
    }

    /**
     * @param  list<string>  $tablas
     * @return array<string, int> filas por tabla.
     */
    private function conteos(array $tablas): array
    {
        $conteos = [];

        foreach ($tablas as $tabla) {
            $conteos[$tabla] = DB::table($tabla)->count();
        }

        return $conteos;
    }

    /**
     * @param  array<string, int>  $conteos  filas por tabla, ya calculadas por {@see self::conteos()}.
     * @param  array<string, int>  $conteosDeApp  filas de cuentas de app por tabla de `TABLAS_FILTRADAS`.
     */
    private function mostrarPlan(string $baseDatos, array $conteos, array $conteosDeApp, int $usuariosPanel): void
    {
        $this->line(__('ui.consola.limpiar_base.tabla_base', ['base' => $baseDatos]));

        $filas = [];
        foreach ($conteosDeApp as $tabla => $conteo) {
            // Las cuentas se muestran siempre, aunque no haya ninguna.
            if ($conteo > 0 || $tabla === 'sec_usuarios') {
                $filas[] = [__(self::TABLAS_FILTRADAS[$tabla]['etiqueta']), $conteo];
            }
        }
        foreach ($conteos as $tabla => $conteo) {
            if ($conteo > 0) {
                $filas[] = [$tabla, $conteo];
            }
        }

        $this->table((array) __('ui.consola.limpiar_base.columnas_plan'), $filas);

        $total = array_sum($conteosDeApp) + array_sum($conteos);
        $this->line(__('ui.consola.limpiar_base.resumen_plan', [
            'panel' => $usuariosPanel,
            'tablas' => count($conteos) + count($conteosDeApp),
            'filas' => $total,
        ]));
    }

    /** Las filas de una tabla de `TABLAS_FILTRADAS` que son de una cuenta de APP. */
    private function filasDeApp(string $tabla): Builder
    {
        $columna = self::TABLAS_FILTRADAS[$tabla]['columna'];

        if ($columna === null) {
            return DB::table($tabla)->where('tipo_cuenta', '!=', 'panel');
        }

        return DB::table($tabla)->whereIn($columna, function (Builder $query): void {
            $query->select('id')->from('sec_usuarios')->where('tipo_cuenta', '!=', 'panel');
        });
    }

    /**
     * Las rutas de archivo de las filas que se van a borrar, recolectadas ANTES de borrarlas.
     *
     * @param  list<string>  $tablas
     * @return list<array{0: string, 1: ?string}> ruta y disco (`null` = el de medios por defecto).
     */
    private function archivosAEliminar(array $tablas): array
    {
        $archivos = [];

        foreach (self::ARCHIVOS_POR_TABLA as $tabla => $definicion) {
            if (! in_array($tabla, $tablas, true)) {
                continue;
            }

            $disco = $definicion['disco'] === null ? null : (string) config($definicion['disco']);

            foreach ($definicion['columnas'] as $columna) {
                foreach (DB::table($tabla)->whereNotNull($columna)->where($columna, '!=', '')->pluck($columna) as $ruta) {
                    $archivos[] = [(string) $ruta, $disco];
                }
            }
        }

        foreach ($this->filasDeApp('sec_usuarios')->whereNotNull(self::COLUMNA_FOTO_USUARIO)->where(self::COLUMNA_FOTO_USUARIO, '!=', '')->pluck(self::COLUMNA_FOTO_USUARIO) as $ruta) {
            $archivos[] = [(string) $ruta, null];
        }

        return $archivos;
    }

    /**
     * Borra las filas en un orden seguro según las claves foráneas reales de la base (los hijos
     * antes que los padres a los que apuntan): nunca desactiva `FOREIGN_KEY_CHECKS` ni ninguna
     * `PRAGMA`, porque en SQLite eso no hace nada dentro de una transacción ya abierta (como la que
     * envuelve este borrado) y en MariaDB sería tocar una configuración de la
     * sesión entera para algo que el orden correcto ya resuelve. Las de `TABLAS_FILTRADAS`
     * entran al orden como nodos más, pero de ellas solo se borran las filas de cuentas de app.
     *
     * @param  list<string>  $tablas
     * @return int filas borradas en total.
     */
    private function borrar(array $tablas): int
    {
        $universo = [...$tablas, ...array_keys(self::TABLAS_FILTRADAS)];
        [$orden, $autoReferencias] = $this->ordenDeBorrado($universo);

        // Una fila que se referencia a sí misma (p. ej. una contraoferta que apunta a la oferta
        // anterior de la MISMA tabla) se desenlaza antes de borrar, para no violar su propia clave.
        foreach ($autoReferencias as [$tabla, $columna]) {
            DB::table($tabla)->whereNotNull($columna)->update([$columna => null]);
        }

        $total = 0;

        foreach ($orden as $tabla) {
            $total += (isset(self::TABLAS_FILTRADAS[$tabla]) ? $this->filasDeApp($tabla) : DB::table($tabla))->delete();
        }

        return $total;
    }

    /**
     * Orden de borrado (Kahn): una tabla sale antes que cualquier otra tabla DEL MISMO UNIVERSO que
     * referencia como clave foránea, así nunca se intenta borrar un padre mientras un hijo todavía
     * apunta a él. Las referencias a una tabla que NO se borra (un catálogo, por ejemplo) no cuentan:
     * esa tabla nunca se toca, así que no puede haber conflicto. Lo que el algoritmo no alcanza a
     * ordenar (no debería pasar con las claves foráneas reales de este esquema) se agrega al final
     * tal cual, para intentarlo igual antes que no borrar nada.
     *
     * @param  list<string>  $universo
     * @return array{0: list<string>, 1: list<array{0: string, 1: string}>} el orden, y las columnas
     *                                                                      autorreferenciadas a desenlazar antes.
     */
    private function ordenDeBorrado(array $universo): array
    {
        // Se deduplica tabla->tabla ANTES de contar el grado de entrada: una tabla puede referenciar
        // a otra por dos columnas (p. ej. `created_by` y `updated_by` apuntan las dos a
        // `sec_usuarios`), y eso es una sola arista a efectos del orden, no dos — si el grado de
        // entrada contara cada columna, nunca llegaría a cero porque el borrado solo decrementa una
        // vez por tabla dequeueada, y la tabla referenciada quedaría varada fuera de orden.
        $aristasCrudas = []; // tabla => {tabla referenciada => true}
        $autoReferencias = [];

        foreach ($this->clavesForaneas($universo) as [$tabla, $columna, $referenciada]) {
            if ($tabla === $referenciada) {
                $autoReferencias[] = [$tabla, $columna];

                continue;
            }

            if (! in_array($referenciada, $universo, true)) {
                continue;
            }

            $aristasCrudas[$tabla][$referenciada] = true;
        }

        $aristas = array_map(
            fn (array $referenciadas): array => array_keys($referenciadas),
            $aristasCrudas,
        );

        $gradoEntrada = array_fill_keys($universo, 0);
        foreach ($aristas as $referenciadas) {
            foreach ($referenciadas as $referenciada) {
                $gradoEntrada[$referenciada]++;
            }
        }

        $listos = array_keys(array_filter($gradoEntrada, fn (int $grado): bool => $grado === 0));
        $orden = [];

        while ($listos !== []) {
            $actual = array_shift($listos);
            $orden[] = $actual;

            foreach ($aristas[$actual] ?? [] as $referenciada) {
                if (--$gradoEntrada[$referenciada] === 0) {
                    $listos[] = $referenciada;
                }
            }
        }

        return [[...$orden, ...array_values(array_diff($universo, $orden))], $autoReferencias];
    }

    /**
     * Las claves foráneas reales de la base, restringidas a las tablas del universo dado (de los
     * dos lados): se leen del motor en cada corrida, nunca de las migraciones, para seguir
     * correctas aunque el esquema cambie.
     *
     * @param  list<string>  $universo
     * @return list<array{0: string, 1: string, 2: string}> tabla, columna, tabla referenciada.
     */
    private function clavesForaneas(array $universo): array
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return DB::table('information_schema.key_column_usage')
                ->whereIn('table_name', $universo)
                ->whereNotNull('referenced_table_name')
                ->whereRaw('table_schema = database()')
                ->get(['table_name', 'column_name', 'referenced_table_name'])
                ->map(fn ($fila): array => [(string) $fila->table_name, (string) $fila->column_name, (string) $fila->referenced_table_name])
                ->all();
        }

        // SQLite: `PRAGMA foreign_key_list` es por tabla, no hay una vista agregada equivalente.
        $claves = [];
        foreach ($universo as $tabla) {
            foreach (DB::select('PRAGMA foreign_key_list("'.$tabla.'")') as $fila) {
                $claves[] = [$tabla, (string) $fila->from, (string) $fila->table];
            }
        }

        return $claves;
    }
}
