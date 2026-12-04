<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claves foráneas de autoría (`created_by` / `updated_by` → `sec_usuarios.id`,
 * `ON DELETE SET NULL`) de las tablas de dominio (ADR 0024). Van al final, y no
 * en cada `create`, porque `sec_usuarios` apunta a `per_personas` y `per_personas`
 * tiene autoría: el ciclo solo se cierra después de crear todas las tablas. Las
 * tablas sin fila acá todavía no tienen la FK (retrofit pendiente, skill modelo-datos).
 */
return new class extends Migration
{
    /** @var array<string, list<string>> tabla => columnas con FK de autoría */
    private array $tablas = [
        'sec_usuarios' => ['created_by', 'updated_by'],
        'ope_drones' => ['created_by', 'updated_by'],
        'dis_versiones_apk' => ['created_by', 'updated_by'],
        'per_bases' => ['created_by', 'updated_by'],
        'per_personas' => ['created_by', 'updated_by'],
        'ope_evidencias' => ['created_by', 'updated_by'],
        'ope_trabajos' => ['created_by', 'updated_by'],
        'ope_actas' => ['created_by', 'updated_by'],
        'ope_sesiones' => ['created_by', 'updated_by'],
        'ope_condiciones' => ['created_by', 'updated_by'],
        'ope_recargas' => ['created_by', 'updated_by'],
        'ope_alertas' => ['created_by', 'updated_by'],
        'ope_incidencias' => ['created_by', 'updated_by'],
        'ope_recepciones_caldo' => ['created_by', 'updated_by'],
        'ope_reportes_tecnicos' => ['created_by', 'updated_by'],
        'ope_sesion_rechazos' => ['created_by', 'updated_by'],
        'sec_permisos' => ['created_by', 'updated_by'],
        'sec_menus' => ['created_by', 'updated_by'],
        'sec_roles' => ['created_by', 'updated_by'],
        'sec_rol_permisos' => ['created_by', 'updated_by'],
        'sec_tokens_dispositivo' => ['created_by', 'updated_by'],
        'sec_usuario_preferencias' => ['created_by', 'updated_by'],
        'sec_usuario_roles' => ['created_by', 'updated_by'],
    ];

    public function up(): void
    {
        foreach ($this->tablas as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $table) use ($columnas): void {
                foreach ($columnas as $columna) {
                    $table->foreign($columna)->references('id')->on('sec_usuarios')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tablas as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $table) use ($columnas): void {
                foreach ($columnas as $columna) {
                    $table->dropForeign([$columna]);
                }
            });
        }
    }
};
