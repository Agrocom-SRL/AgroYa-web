<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Vistas de solo lectura del informe del equipo frente a los independientes (módulo `Metricas`, ADR 0012): un aviso de nueva
 * solicitud o una oferta enviada por fila, con su operador. Los trabajos adjudicados salen de `vw_metricas_solicitudes`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $p = DB::getTablePrefix();

        DB::statement("DROP VIEW IF EXISTS `{$p}vw_metricas_avisos_operador`");
        DB::statement(<<<SQL
            CREATE VIEW `{$p}vw_metricas_avisos_operador` AS
            SELECT id AS aviso_id, proveedor_id, avisado_en
            FROM `{$p}neg_solicitud_avisos`
            WHERE deleted_at IS NULL
        SQL);

        DB::statement("DROP VIEW IF EXISTS `{$p}vw_metricas_ofertas_operador`");
        DB::statement(<<<SQL
            CREATE VIEW `{$p}vw_metricas_ofertas_operador` AS
            SELECT id AS oferta_id, proveedor_id, created_at AS ofrecida_en
            FROM `{$p}neg_ofertas`
            WHERE deleted_at IS NULL AND autor = 'proveedor'
        SQL);
    }

    public function down(): void
    {
        $p = DB::getTablePrefix();

        DB::statement("DROP VIEW IF EXISTS `{$p}vw_metricas_ofertas_operador`");
        DB::statement("DROP VIEW IF EXISTS `{$p}vw_metricas_avisos_operador`");
    }
};
