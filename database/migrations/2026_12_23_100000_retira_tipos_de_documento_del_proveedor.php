<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Documentos del proveedor en Bolivia (ADR 0053): el catálogo vigente de `prv_documentos.tipo` queda en
 * `cedula_identidad` (cédula de identidad) y `licencia_conducir` (licencia de conducir); los códigos
 * anteriores `identidad` y `licencia_piloto` se renombran en las filas guardadas. Los demás tipos
 * (habilitación y registro del dron, seguro, certificado de fumigación, antecedentes, otro) y todo documento
 * de un dron dejan de existir como requisito.
 *
 * Decisión: no se borra ninguna fila ni archivo (la auditoría y el invariante 8 lo piden). Las filas de tipos
 * retirados y las de sujeto `dron` se marcan con `deleted_at` (borrado lógico): salen de toda lectura, del
 * cálculo de documentos faltantes y de los vencimientos, y el archivo sigue en el disco privado hasta que la
 * eliminación de la cuenta lo purgue. El CHECK de `tipo` admite el catálogo vigente y los tipos retirados, porque esas filas conservan su tipo.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array RETIRADOS = ['habilitacion_dron', 'seguro_responsabilidad', 'registro_dron', 'certificado_fumigacion', 'antecedentes', 'otro'];

    public function up(): void
    {
        $this->cambiarCheck(['cedula_identidad', 'licencia_conducir', 'identidad', 'licencia_piloto', ...self::RETIRADOS]);

        DB::table('prv_documentos')->where('tipo', 'identidad')->update(['tipo' => 'cedula_identidad']);
        DB::table('prv_documentos')->where('tipo', 'licencia_piloto')->update(['tipo' => 'licencia_conducir']);

        DB::table('prv_documentos')
            ->whereNull('deleted_at')
            ->where(fn ($consulta) => $consulta->whereIn('tipo', self::RETIRADOS)->orWhere('sujeto_tipo', 'dron'))
            ->update(['deleted_at' => now()]);

        // El catálogo vigente más los tipos retirados que conservan las filas con borrado lógico.
        $this->cambiarCheck(['cedula_identidad', 'licencia_conducir', ...self::RETIRADOS]);
    }

    public function down(): void
    {
        $this->cambiarCheck(['cedula_identidad', 'licencia_conducir', 'identidad', 'licencia_piloto', ...self::RETIRADOS]);

        DB::table('prv_documentos')->where('tipo', 'cedula_identidad')->update(['tipo' => 'identidad']);
        DB::table('prv_documentos')->where('tipo', 'licencia_conducir')->update(['tipo' => 'licencia_piloto']);

        // Devuelve a la vista las filas retiradas en `up()` (las que tienen un tipo retirado o son de un dron).
        DB::table('prv_documentos')
            ->whereNotNull('deleted_at')
            ->where(fn ($consulta) => $consulta->whereIn('tipo', self::RETIRADOS)->orWhere('sujeto_tipo', 'dron'))
            ->update(['deleted_at' => null]);

        $this->cambiarCheck(['identidad', 'licencia_piloto', ...self::RETIRADOS]);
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
