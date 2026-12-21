<?php

namespace Database\Seeders\Catalogo;

use Illuminate\Database\Seeder;

/**
 * Orquestador de la familia catálogo (insumos §7.1): corre en todos los
 * entornos, producción incluida.
 *
 * Los seeders de catálogo llegan con sus módulos: roles y permisos sec_*
 * (Seguridad, HU-01), el menú del panel, las categorías de insumo
 * (Operaciones) y el proveedor propio (marketplace).
 */
class CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SeguridadSeeder::class);
        // Depende de sec_permisos ya sembrado por SeguridadSeeder (arriba):
        // gatea el ítem "Usuarios" con seguridad.usuario.ver.
        $this->call(SecMenuSeeder::class);
        // HU-79 (tarea 110): categorías de insumo (sólido/líquido) de la
        // orden de aplicación — sin dependencia de los anteriores.
        $this->call(OperacionesCategoriasInsumoSeeder::class);
        // ADR 0045: departamentos y provincias oficiales de Bolivia (INE), de solo lectura.
        $this->call(UbicacionesSeeder::class);
        // Cultivos que la app del cliente sugiere al describir un terreno (el administrador los mantiene en el panel).
        $this->call(CultivosSeeder::class);
        // Marketplace (ADR 0028 y 0036): el proveedor propio (Agrocom).
        $this->call(ProveedorPropioSeeder::class);
        // Datos reales de la organización (Empresa y Sitio público): solo completa lo vacío.
        $this->call(DatosOrganizacionSeeder::class);
        // Documentos legales y de ayuda versionados (ADR 0099 punto 7): siembra el catálogo y, si falta, la
        // primera versión publicada de cada uno desde el texto que hoy vive en `lang/es/legal.php` y `lang/es/sitio.php`.
        $this->call(LegalDocumentosSeeder::class);
    }
}
