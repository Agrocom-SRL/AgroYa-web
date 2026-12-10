<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ntf_preferencias_avisos` — módulo NTF (ADR 0072). Qué avisos le suenan a la cuenta: un interruptor general y la lista de
 * categorías que apagó. Se guardan solo las apagadas: sin fila, o con una categoría nueva, todo está encendido.
 *
 * Migra el valor de `neg_preferencias.nuevas_solicitudes`: quien lo tenía apagado queda con la categoría `nuevas_solicitudes`
 * apagada (la columna vieja se conserva, sin uso). Aditiva y reversible: `down()` devuelve el valor a la columna vieja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ntf_preferencias_avisos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->boolean('general')->default(true);
            $table->json('categorias_apagadas')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['usuario_id'], 'ntf_preferencias_avisos_usuario_id_unique');
        });

        if (! Schema::hasTable('neg_preferencias')) {
            return;
        }

        foreach (DB::table('neg_preferencias')->where('nuevas_solicitudes', false)->pluck('usuario_id') as $usuarioId) {
            DB::table('ntf_preferencias_avisos')->insert([
                'usuario_id' => $usuarioId,
                'general' => true,
                'categorias_apagadas' => json_encode(['nuevas_solicitudes'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('neg_preferencias')) {
            foreach (DB::table('ntf_preferencias_avisos')->get(['usuario_id', 'categorias_apagadas']) as $fila) {
                $apagadas = json_decode((string) $fila->categorias_apagadas, true);

                if (is_array($apagadas) && in_array('nuevas_solicitudes', $apagadas, true)) {
                    DB::table('neg_preferencias')->where('usuario_id', $fila->usuario_id)->update(['nuevas_solicitudes' => false]);
                }
            }
        }

        Schema::dropIfExists('ntf_preferencias_avisos');
    }
};
