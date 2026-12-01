<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Documentos del proveedor y del piloto (ADR 0054, sustituye al 0053): tres fotos obligatorias, `selfie`,
 * `cedula_anverso` y `cedula_reverso`. La licencia de conducir deja de ser un documento.
 *
 * Datos existentes (solo de prueba, invariante 15): `cedula_identidad` pasa a `cedula_anverso`; las filas de
 * `licencia_conducir` se marcan con `deleted_at` (borrado lógico, sin DROP ni borrado de archivos: la
 * eliminación de la cuenta los purga). El CHECK de `tipo` admite el catálogo vigente y los tipos retirados,
 * porque esas filas conservan su tipo. Las columnas `licencia_*` y `categoria_habilitacion` de `prv_pilotos`
 * quedan sin cambios (nullable, sin uso en el registro del proveedor).
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array RETIRADOS = ['habilitacion_dron', 'seguro_responsabilidad', 'registro_dron', 'certificado_fumigacion', 'antecedentes', 'otro'];

    public function up(): void
    {
        $this->cambiarCheck(['selfie', 'cedula_anverso', 'cedula_reverso', 'cedula_identidad', 'licencia_conducir', ...self::RETIRADOS]);

        DB::table('prv_documentos')->where('tipo', 'cedula_identidad')->update(['tipo' => 'cedula_anverso']);
        DB::table('prv_documentos')->where('tipo', 'licencia_conducir')->whereNull('deleted_at')->update(['deleted_at' => now()]);

        $this->cambiarCheck(['selfie', 'cedula_anverso', 'cedula_reverso', 'licencia_conducir', ...self::RETIRADOS]);
    }

    public function down(): void
    {
        $this->cambiarCheck(['selfie', 'cedula_anverso', 'cedula_reverso', 'cedula_identidad', 'licencia_conducir', ...self::RETIRADOS]);

        // Sin pérdida de datos: devuelve a la vista las licencias (los demás tipos retirados siguen retirados) y renombra la cara frontal.
        DB::table('prv_documentos')->where('tipo', 'cedula_anverso')->update(['tipo' => 'cedula_identidad']);
        DB::table('prv_documentos')->where('tipo', 'licencia_conducir')->whereNotNull('deleted_at')->update(['deleted_at' => null]);
        // La selfie y el reverso no existían: se retiran con borrado lógico para que cumplan el CHECK anterior.
        DB::table('prv_documentos')->whereIn('tipo', ['selfie', 'cedula_reverso'])->whereNull('deleted_at')->update(['deleted_at' => now()]);

        $this->cambiarCheck(['selfie', 'cedula_reverso', 'cedula_identidad', 'licencia_conducir', ...self::RETIRADOS]);
    }

    /** @param  list<string>  $tipos */
    private function cambiarCheck(array $tipos): void
    {
        // Solo pgsql: SQLite no soporta ADD CONSTRAINT (tests/Unit no migran).
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $prefijo = DB::getTablePrefix();
        $lista = "'".implode("', '", $tipos)."'";

        DB::statement("ALTER TABLE {$prefijo}prv_documentos DROP CONSTRAINT {$prefijo}prv_documentos_tipo_chk");
        DB::statement("ALTER TABLE {$prefijo}prv_documentos ADD CONSTRAINT {$prefijo}prv_documentos_tipo_chk CHECK (tipo IN ({$lista}))");
    }
};
