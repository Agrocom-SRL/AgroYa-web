<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fase 1 de la reorganización del panel (`docs/diseno/reorganizacion-panel.md`, §3.1 y §5): agrupa las cuentas de las
 * apps en el módulo Cuentas (Clientes, Operadores, Proveedores y Drones) y la cola de documentos en el módulo nuevo
 * Verificación junto con los cambios de datos personales (que salen de Atención), y pone Solicitudes primero en Mercado
 * y Soporte primero en Atención. `SecMenuSeeder` hace lo mismo, pero producción no vuelve a
 * sembrar: esta migración ajusta las bases ya sembradas.
 *
 * El módulo Cuentas es la fila del viejo módulo Proveedores, renombrada con su mismo id, y cada ítem conserva su fila
 * (id, permiso y bitácora): cambian `label`, `padre_id`, `orden` y `ruta` (las rutas viejas de `GET` responden 301 a
 * las nuevas). Los permisos no cambian en esta fase. Idempotente: cada paso actúa solo si la etiqueta vieja existe y la
 * nueva todavía no. `down()` deshace el camino.
 */
return new class extends Migration
{
    /** Ítems movidos: etiqueta vieja → [etiqueta nueva, módulo nuevo, orden nuevo, ruta nueva, orden viejo, ruta vieja]. */
    private const ITEMS = [
        'menu.atencion.items.clientes' => ['menu.cuentas.items.clientes', 'menu.cuentas.label', 1, 'panel.cuentas.clientes.index', 1, 'panel.clientes.index'],
        'menu.proveedores.items.operadores' => ['menu.cuentas.items.operadores', 'menu.cuentas.label', 2, 'panel.cuentas.operadores.index', 2, 'panel.operadores.index'],
        'menu.proveedores.items.proveedores' => ['menu.cuentas.items.proveedores', 'menu.cuentas.label', 3, 'panel.cuentas.proveedores.index', 1, 'panel.proveedores.index'],
        'menu.proveedores.items.drones_flota' => ['menu.cuentas.items.drones', 'menu.cuentas.label', 4, 'panel.cuentas.drones.index', 3, 'panel.drones-flota.index'],
        'menu.proveedores.items.documentos' => ['menu.verificacion.items.documentos', 'menu.verificacion.label', 1, 'panel.verificacion.documentos.index', 4, 'panel.documentos.index'],
        'menu.atencion.items.solicitudes_datos' => ['menu.verificacion.items.cambios_de_datos', 'menu.verificacion.label', 2, 'panel.verificacion.cambios-de-datos.index', 5, 'panel.solicitudes-datos.index'],
    ];

    /** Orden de los módulos raíz: etiqueta → [nuevo, viejo]. */
    private const MODULOS = [
        'menu.atencion.label' => [4, 3],
        'menu.seguridad.label' => [5, 4],
        'menu.sistema.label' => [6, 5],
    ];

    /** Orden de los ítems que se quedan en su módulo: etiqueta → [nuevo, viejo]. */
    private const ORDEN_ITEMS = [
        'menu.solicitudes.items.solicitudes' => [1, 2],
        'menu.solicitudes.items.metricas' => [2, 1],
        'menu.atencion.items.soporte' => [1, 3],
        'menu.atencion.items.reclamos' => [2, 2],
        'menu.atencion.items.reportes_chat' => [3, 4],
    ];

    public function up(): void
    {
        $this->renombrarRaiz('menu.proveedores.label', 'menu.cuentas.label', 'menu.cuentas.descripcion', 'manage_accounts');
        $this->asegurarVerificacion();

        foreach (self::MODULOS as $etiqueta => [$nuevo]) {
            $this->ordenar($etiqueta, $nuevo, raiz: true);
        }

        foreach (self::ITEMS as $viejo => [$nuevo, $modulo, $orden, $ruta]) {
            $this->moverItem($viejo, $nuevo, $modulo, $orden, $ruta);
        }

        foreach (self::ORDEN_ITEMS as $etiqueta => [$nuevo]) {
            $this->ordenar($etiqueta, $nuevo, raiz: false);
        }
    }

    public function down(): void
    {
        $this->renombrarRaiz('menu.cuentas.label', 'menu.proveedores.label', 'menu.proveedores.descripcion', 'local_shipping');

        foreach (self::ITEMS as $viejo => [$nuevo, , , , $ordenViejo, $rutaVieja]) {
            $moduloViejo = str_starts_with($viejo, 'menu.atencion.') ? 'menu.atencion.label' : 'menu.proveedores.label';
            $this->moverItem($nuevo, $viejo, $moduloViejo, $ordenViejo, $rutaVieja);
        }

        DB::table('sec_menus')
            ->whereNull('padre_id')
            ->where('label', 'menu.verificacion.label')
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);

        foreach (self::MODULOS as $etiqueta => [, $viejo]) {
            $this->ordenar($etiqueta, $viejo, raiz: true);
        }

        foreach (self::ORDEN_ITEMS as $etiqueta => [, $viejo]) {
            $this->ordenar($etiqueta, $viejo, raiz: false);
        }
    }

    private function renombrarRaiz(string $viejo, string $nuevo, string $descripcion, string $icono): void
    {
        if ($this->raiz($nuevo) !== null) {
            return;
        }

        DB::table('sec_menus')
            ->whereNull('padre_id')
            ->where('label', $viejo)
            ->whereNull('deleted_at')
            ->update(['label' => $nuevo, 'descripcion' => $descripcion, 'icono' => $icono, 'updated_at' => now()]);
    }

    private function asegurarVerificacion(): void
    {
        if ($this->raiz('menu.verificacion.label') !== null) {
            return;
        }

        $borrada = DB::table('sec_menus')->whereNull('padre_id')->where('label', 'menu.verificacion.label')->value('id');

        if ($borrada !== null) {
            DB::table('sec_menus')->where('id', $borrada)->update(['deleted_at' => null, 'orden' => 3, 'updated_at' => now()]);

            return;
        }

        // Una base vacía (sin catálogo sembrado) la recibe del seeder, no de esta migración.
        if (! DB::table('sec_menus')->exists()) {
            return;
        }

        DB::table('sec_menus')->insert([
            'label' => 'menu.verificacion.label',
            'descripcion' => 'menu.verificacion.descripcion',
            'icono' => 'verified_user',
            'ruta' => null,
            'orden' => 3,
            'padre_id' => null,
            'permiso_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function moverItem(string $viejo, string $nuevo, string $modulo, int $orden, string $ruta): void
    {
        $padre = $this->raiz($modulo);

        if ($padre === null || DB::table('sec_menus')->where('label', $nuevo)->whereNull('deleted_at')->exists()) {
            return;
        }

        DB::table('sec_menus')
            ->where('label', $viejo)
            ->whereNotNull('padre_id')
            ->whereNull('deleted_at')
            ->update(['label' => $nuevo, 'padre_id' => $padre, 'orden' => $orden, 'ruta' => $ruta, 'updated_at' => now()]);
    }

    private function ordenar(string $etiqueta, int $orden, bool $raiz): void
    {
        DB::table('sec_menus')
            ->where('label', $etiqueta)
            ->when($raiz, fn ($q) => $q->whereNull('padre_id'), fn ($q) => $q->whereNotNull('padre_id'))
            ->whereNull('deleted_at')
            ->update(['orden' => $orden, 'updated_at' => now()]);
    }

    private function raiz(string $etiqueta): ?int
    {
        $id = DB::table('sec_menus')->whereNull('padre_id')->where('label', $etiqueta)->whereNull('deleted_at')->value('id');

        return $id === null ? null : (int) $id;
    }
};
