<?php

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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
        // Reentrante: mientras exista la tabla vieja, la nueva de un intento cortado se rehace sin perder nada.
        $hayVieja = Schema::hasTable('sol_cliente_contactos');

        if ($hayVieja) {
            Schema::dropIfExists('sec_contactos_referencia');
        } elseif (Schema::hasTable('sec_contactos_referencia')) {
            return; // Ya se había trasladado todo: solo faltó anotar la migración.
        }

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
            $table->unique(['usuario_id', 'telefono_vigente'], 'sec_contactos_referencia_usuario_telefono_vigente_unique');
        });

        // Las filas viejas de la bitácora guardan nombres y números de terceros y ya ninguna eliminación las alcanzaría.
        $this->redactarBitacoraVieja();

        // Las pruebas levantan la tabla nueva sin la vieja: ahí no hay nada que trasladar.
        if ($hayVieja) {
            $this->trasladar();
        }
    }

    private function redactarBitacoraVieja(): void
    {
        if (! Schema::hasTable('plt_bitacoras')) {
            return;
        }

        $ids = DB::table('plt_bitacoras')->where('tabla', 'sol_cliente_contactos')->distinct()->pluck('registro_id')
            ->map(static fn ($id): int => (int) $id)->all();

        foreach (array_chunk($ids, 500) as $lote) {
            (new RedactarBitacora)->registros('sol_cliente_contactos', $lote, [...RedactarBitacora::CLAVES_PERSONALES, 'cargo']);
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
            $clave = $fila->usuario_id.'|'.mb_strtolower(Str::ascii($datos['telefono']));

            if ($fila->deleted_at === null) {
                // Sin número o repetido no puede quedar vigente: se conserva como baja lógica.
                if ($datos['telefono'] === '' || isset($vigentes[$clave])) {
                    $datos['deleted_at'] = $fila->updated_at ?? $fila->created_at ?? now();
                } else {
                    $vigentes[$clave] = true;
                }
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

        // Un intento anterior pudo cortarse entre quitar la clave foránea y la columna.
        if (Schema::hasColumn('sol_solicitudes_servicio', 'contacto_id')) {
            $tieneForanea = collect(Schema::getForeignKeys('sol_solicitudes_servicio'))->contains(fn (array $clave): bool => $clave['columns'] === ['contacto_id']);

            Schema::table('sol_solicitudes_servicio', function (Blueprint $table) use ($tieneForanea) {
                if ($tieneForanea) {
                    $table->dropForeign(['contacto_id']);
                }
                $table->dropColumn('contacto_id');
            });
        }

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
