<?php

use Database\Seeders\AdminPlataformaSeeder;
use Database\Seeders\Catalogo\ProveedorPropioSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vaciado único de la beta (decisión del dueño, 2026-12-15): la beta pasa a pruebas con datos REALES y con el ingreso
 * por celular (ADR 0082), así que se borran todas las cuentas y todos los datos de negocio que dejó la etapa de demo.
 * Corre UNA sola vez, con el `php artisan migrate --force` del despliegue (deploy/servidor/desplegar), que antes deja
 * un respaldo completo de la base en `~/agroya-backups/pre-<versión>-<fecha>.sql`.
 *
 * Conserva el esquema y estas tablas (catálogo que siembra `CatalogoSeeder`, configuración del panel y datos de la
 * organización), con sus columnas de autoría (`created_by`, `updated_by`) en NULL porque las cuentas que
 * apuntaban ya no existen:
 *
 *   migrations
 *   sec_roles, sec_permisos, sec_rol_permisos, sec_menus   (SeguridadSeeder, SecMenuSeeder)
 *   ope_categorias_insumo                                  (OperacionesCategoriasInsumoSeeder)
 *   sol_departamentos, sol_provincias                      (UbicacionesSeeder)
 *   sol_cultivos                                           (CultivosSeeder; el panel los mantiene)
 *   mez_productos                                          (catálogo de productos del panel)
 *   plt_configuraciones                                    (WhatsApp, correo, mapas…: no se toca)
 *   sec_datos_empresa, sec_datos_sitio                     (datos de la organización y del sitio público)
 *   dis_versiones_apk                                      (versiones publicadas de la app)
 *
 * Todas las demás tablas se vacían: cuentas (de app y de panel), personas, clientes, proveedores, operadores, equipos,
 * drones, terrenos, solicitudes, ofertas, chat, operaciones, calificaciones, reclamos, soporte, notificaciones,
 * dispositivos y tokens, verificaciones de teléfono, documentos, bitácora, sesiones, colas y caché. Las tablas se
 * listan del esquema real, así que una tabla nueva que no esté arriba también se vacía.
 *
 * Al final vuelve a sembrar el proveedor propio (Agrocom, sin drones: los drones eran de la demo) y crea la única
 * cuenta del panel, `admin` / `0000` con el rol `administrador`, con la misma lógica de {@see AdminPlataformaSeeder}.
 *
 * En MariaDB usa TRUNCATE con las claves foráneas desactivadas: no dispara los triggers (la sesión validada inmutable
 * impediría el DELETE) y reinicia los autoincrementales. En SQLite (pruebas) usa DELETE. Fuera de transacción para
 * que SQLite acepte desactivar las claves foráneas.
 *
 * Los archivos subidos de las cuentas borradas (documentos, fotos, adjuntos) NO se borran aquí: viven en el disco
 * configurado por entorno (local o R2) y quedan huérfanos; ver docs/seguridad/despliegue.md.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** @var list<string> */
    private const CONSERVADAS = [
        'migrations',
        'sec_roles',
        'sec_permisos',
        'sec_rol_permisos',
        'sec_menus',
        'ope_categorias_insumo',
        'sol_departamentos',
        'sol_provincias',
        'sol_cultivos',
        'mez_productos',
        'plt_configuraciones',
        'sec_datos_empresa',
        'sec_datos_sitio',
        'dis_versiones_apk',
    ];

    /** @var list<string> */
    private const AUTORIA = ['created_by', 'updated_by'];

    public function up(): void
    {
        $prefijo = DB::connection()->getTablePrefix();
        $motor = DB::connection()->getDriverName();

        $tablas = array_filter(
            array_map(
                fn (string $tabla): string => $prefijo !== '' && str_starts_with($tabla, $prefijo) ? substr($tabla, strlen($prefijo)) : $tabla,
                Schema::getTableListing(schemaQualified: false),
            ),
            fn (string $tabla): bool => ! str_starts_with($tabla, 'sqlite_'),
        );

        Schema::disableForeignKeyConstraints();

        try {
            // Primero la autoría de lo que se conserva: el UPDATE dispara la bitácora, que se vacía después.
            foreach (array_intersect($tablas, self::CONSERVADAS) as $tabla) {
                $this->limpiarAutoria($tabla);
            }

            foreach (array_diff($tablas, self::CONSERVADAS) as $tabla) {
                if ($motor === 'sqlite') {
                    DB::table($tabla)->delete();
                } else {
                    DB::table($tabla)->truncate();
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        (new ProveedorPropioSeeder)->run();
        (new AdminPlataformaSeeder)->run();
    }

    /** No se puede deshacer: los datos borrados solo vuelven desde el respaldo previo al despliegue. */
    public function down(): void {}

    private function limpiarAutoria(string $tabla): void
    {
        foreach (self::AUTORIA as $columna) {
            if (Schema::hasColumn($tabla, $columna)) {
                DB::table($tabla)->whereNotNull($columna)->update([$columna => null]);
            }
        }
    }
};
