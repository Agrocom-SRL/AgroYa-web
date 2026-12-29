<?php

declare(strict_types=1);

/**
 * La convención de nombres del esquema (docs/base-de-datos/convencion.md),
 * escrita una sola vez para las dos pruebas que la vigilan:
 *
 *   - tests/Unit/ConvencionEsquemaTest.php lee las migraciones (sin base);
 *   - bin/probar-esquema-mariadb lee information_schema de la MariaDB real,
 *     incluidos los nombres que Laravel genera solo y los CHECK.
 *
 * Si cambia la convención, cambia aquí y en el documento, en el mismo commit.
 */
final class ConvencionEsquema
{
    /**
     * Largo máximo de un nombre lógico (tabla, columna, índice, clave foránea
     * o CHECK): los 64 caracteres de MariaDB menos 8 reservados para un
     * `DB_TABLE_PREFIX` como `agrocom_`.
     */
    public const LIMITE = 56;

    /** Prefijo de tabla => módulo que la escribe. */
    public const PREFIJOS = [
        'cal' => 'Calificaciones',
        'dis' => 'Distribución del APK',
        'flo' => 'Flota',
        'leg' => 'Legal',
        'man' => 'Mantenimiento (sistema anterior)',
        'mez' => 'Mezclas (sistema anterior)',
        'neg' => 'Negociacion',
        'ind' => 'Indicadores',
        'ntf' => 'Notificaciones',
        'ope' => 'Operaciones (sistema anterior, salvo ope_drones)',
        'per' => 'Personal (sistema anterior)',
        'plt' => 'Compartido (plataforma)',
        'prv' => 'Proveedores',
        'rcl' => 'Reclamos',
        'sec' => 'Seguridad',
        'sol' => 'Solicitudes',
        'sop' => 'Soporte',
        'ver' => 'Verificacion',
        'respaldo' => 'Respaldo de datos retirados (invariante 15)',
    ];

    /** Tablas que crea y lee el framework con el nombre que él espera. */
    public const TABLAS_DEL_FRAMEWORK = [
        'cache', 'cache_locks', 'failed_jobs', 'jobs', 'job_batches', 'migrations',
        'password_reset_tokens', 'sessions',
    ];

    /**
     * Nombres cuyo nombre completo pasa de LIMITE aun sin `_id`/`_codigo`:
     * sus columnas se resumen en un descriptor (regla 3 de la abreviación).
     * Un nombre nuevo de esta lista se agrega también a la tabla del documento.
     *
     * @var list<string>
     */
    public const DESCRIPTORES = [
        'cal_calificaciones_sujeto_activo_unique',
        'ope_evidencias_equipo_foto_ciclo_bateria_activo_unique',
        'ope_evidencias_equipo_foto_ciclo_bateria_foreign',
        'per_equipo_accesorios_equipo_accesorio_activo_unique',
        'sec_codigos_verificacion_usuario_proposito_index',
        'sec_personas_documento_activo_unique',
        'sec_tokens_dispositivo_usuario_uuid_activo_unique',
        'neg_mensajes_coherencia_check',
        'ope_condiciones_autorizado_observacion_check',
        'sol_solicitudes_servicio_cancelacion_check',
        'sol_solicitudes_servicio_urgencia_check',
        'sol_solicitudes_servicio_ventana_check',
    ];

    /** Sufijos de columna de una clave foránea. */
    public const SUFIJOS_DE_CLAVE_FORANEA = ['_id', '_codigo', '_por'];

    /**
     * Nombre de un índice, clave foránea o CHECK según la regla:
     * `<tabla>_<columnas>_<sufijo>`; si pasa de LIMITE, sin `_id`/`_codigo`.
     *
     * @param  list<string>  $columnas  columnas base, con la condición del único
     *                                  parcial (`activo`, `vigente`…) al final
     */
    public static function nombre(string $tabla, array $columnas, string $sufijo): string
    {
        $nombre = $tabla.'_'.implode('_', $columnas).'_'.$sufijo;

        if (strlen($nombre) <= self::LIMITE) {
            return $nombre;
        }

        $cortas = array_map(static fn (string $c): string => (string) preg_replace('/_(id|codigo)$/', '', $c), $columnas);

        return $tabla.'_'.implode('_', $cortas).'_'.$sufijo;
    }

    /**
     * Nombre de un índice sobre columnas que pueden ser generadas: cada
     * columna generada se escribe por su columna base y la condición común va
     * una sola vez, al final.
     *
     * @param  list<string>  $columnas
     * @param  array<string, string>  $bases  columna generada => columna base
     */
    public static function nombreDeIndice(string $tabla, array $columnas, bool $unico, array $bases): string
    {
        $partes = [];
        $condicion = null;

        foreach ($columnas as $columna) {
            $base = $bases[$columna] ?? null;

            if ($base === null) {
                $partes[] = $columna;

                continue;
            }

            $partes[] = $base;
            $condicion = substr($columna, strlen($base) + 1);
        }

        if ($condicion !== null) {
            $partes[] = $condicion;
        }

        return self::nombre($tabla, $partes, $unico ? 'unique' : 'index');
    }

    /** ¿El nombre real cumple con el esperado (o es un descriptor registrado)? */
    public static function cumple(string $real, string $esperado, string $tabla, string $sufijo): bool
    {
        if ($real === $esperado) {
            return strlen($real) <= self::LIMITE;
        }

        return in_array($real, self::DESCRIPTORES, true)
            && str_starts_with($real, $tabla.'_')
            && str_ends_with($real, '_'.$sufijo)
            && strlen($real) <= self::LIMITE;
    }

    /**
     * Lo que incumple el nombre de una tabla: minúsculas snake_case, prefijo
     * de módulo registrado, entidad en plural (alguna palabra termina en `s`)
     * y largo.
     *
     * @return list<string>
     */
    public static function violacionesDeTabla(string $tabla): array
    {
        if (in_array($tabla, self::TABLAS_DEL_FRAMEWORK, true)) {
            return [];
        }

        $violaciones = [];

        if (preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)+$/', $tabla) !== 1) {
            $violaciones[] = "{$tabla}: no es snake_case en minúsculas";
        }

        $partes = explode('_', $tabla);
        $prefijo = array_shift($partes);

        if (! array_key_exists($prefijo, self::PREFIJOS)) {
            $violaciones[] = "{$tabla}: el prefijo «{$prefijo}_» no está en la tabla de módulos";
        }

        if (array_filter($partes, static fn (string $p): bool => str_ends_with($p, 's')) === []) {
            $violaciones[] = "{$tabla}: la entidad va en plural";
        }

        if (strlen($tabla) > self::LIMITE) {
            $violaciones[] = "{$tabla}: pasa de ".self::LIMITE.' caracteres';
        }

        return $violaciones;
    }

    /** ¿La columna nombra una clave foránea según la convención? */
    public static function esColumnaDeClaveForanea(string $columna): bool
    {
        foreach (self::SUFIJOS_DE_CLAVE_FORANEA as $sufijo) {
            if (str_ends_with($columna, $sufijo)) {
                return true;
            }
        }

        return false;
    }

    /** Quita `DB_TABLE_PREFIX` de un nombre que Laravel generó con él. */
    public static function sinPrefijo(string $nombre, string $prefijo): string
    {
        return $prefijo !== '' && str_starts_with($nombre, $prefijo) ? substr($nombre, strlen($prefijo)) : $nombre;
    }
}
