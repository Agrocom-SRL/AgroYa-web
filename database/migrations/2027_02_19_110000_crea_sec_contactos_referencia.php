<?php

use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0109: los contactos de referencia pasan de la ficha de cliente (`sol_cliente_contactos`) a la cuenta
 * (`sec_contactos_referencia`), para las dos apps. Copia todas las filas sin perder ninguna: un número repetido
 * dentro de la cuenta queda como baja lógica (no puede haber dos vigentes) y una cuenta con más de cinco los conserva.
 * Se retiran el cargo, la marca de principal y `sol_solicitudes_servicio.contacto_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_contactos_referencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('nombre', 150);
            $table->string('telefono', 30);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['usuario_id', 'deleted_at'], 'sec_contactos_referencia_usuario_id_deleted_at_index');

            // Un número no se repite entre los vigentes de una cuenta (columna generada: NULL nunca choca).
            $table->string('telefono_vigente', 30)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `telefono` END')->invisible();
            $table->unique(['usuario_id', 'telefono_vigente'], 'sec_contactos_referencia_usuario_telefono_unique');
        });

        // Las pruebas levantan la tabla nueva sin la vieja: ahí no hay nada que trasladar.
        if (Schema::hasTable('sol_cliente_contactos')) {
            $this->trasladar();
        }
    }

    private function trasladar(): void
    {
        $vigentes = [];
        $filas = DB::table('sol_cliente_contactos as c')
            ->join('sol_clientes as k', 'k.id', '=', 'c.cliente_id')
            ->orderByDesc('c.es_principal')->orderBy('c.id')
            ->get(['k.usuario_id', 'c.nombre', 'c.telefono', 'c.created_by', 'c.updated_by', 'c.created_at', 'c.updated_at', 'c.deleted_at']);

        foreach ($filas as $fila) {
            $datos = (array) $fila;
            $datos['telefono'] = $this->aE164($fila->telefono);
            $clave = $fila->usuario_id.'|'.$datos['telefono'];

            if ($fila->deleted_at === null) {
                if (isset($vigentes[$clave])) {
                    $datos['deleted_at'] = $fila->updated_at ?? $fila->created_at;
                }
                $vigentes[$clave] = true;
            }

            DB::table('sec_contactos_referencia')->insert($datos);
        }

        $this->retirarColumnaDeContacto();

        Schema::dropIfExists('sol_cliente_contactos');
    }

    /** SQLite reconstruye la tabla al quitar una clave foránea y sus vistas lo impiden: se apartan y se recrean. */
    private function retirarColumnaDeContacto(): void
    {
        $vistas = DB::getDriverName() === 'sqlite' ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'view'") : [];

        foreach ($vistas as $vista) {
            DB::statement('DROP VIEW "'.$vista->name.'"');
        }

        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contacto_id');
        });

        foreach ($vistas as $vista) {
            DB::statement($vista->sql);
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás (ADR 0109): el producto está en beta y no conserva la forma vieja.
        Schema::dropIfExists('sec_contactos_referencia');
    }

    /** E.164 (Bolivia por defecto); lo que no se reconoce se conserva como estaba. */
    private function aE164(string $crudo): string
    {
        return ReglasDeContacto::telefono($crudo) ?? trim($crudo);
    }
};
