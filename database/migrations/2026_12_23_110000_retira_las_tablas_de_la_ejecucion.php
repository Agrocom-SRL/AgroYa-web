<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retira las tablas de la ejecución del servicio (ADR 0052): el avance del piloto (`neg_avances`), sus
 * fotos (`neg_evidencias`), la última ubicación (`neg_ubicaciones`), el pago confirmado
 * (`neg_pagos_confirmados`) y el precio final confirmado (`neg_precios_finales_confirmados`). Los
 * endpoints que las escribían ya no existen y ninguna lectura queda. Borrar `neg_ubicaciones` elimina
 * también las últimas posiciones de piloto que hubieran quedado (privacidad, ADR 0040).
 *
 * Esta migración borra datos: es válida solo mientras no haya datos reales (excepción del invariante 15
 * de CLAUDE.md, beta con datos de prueba). `down()` recrea las tablas vacías, con su forma original, y
 * no devuelve las filas; los archivos de fotos ya subidos no se tocan acá (los respaldos y
 * `medios:regenerar` ya no los consideran).
 *
 * Las columnas de `sol_solicitudes_servicio` (`hectareas_ejecutadas`, `porcentaje_avance`, `iniciada_en`,
 * `ultimo_avance_en`, `cierre_solicitado_en`) no se tocan: las usan el cierre por el cliente y el
 * serializador. El estado `en_ejecucion` tampoco se quita de la máquina de estados.
 */
return new class extends Migration
{
    /** En el orden en que se borran: primero las que dependen de otras. */
    private const TABLAS = [
        'neg_evidencias',
        'neg_avances',
        'neg_ubicaciones',
        'neg_pagos_confirmados',
        'neg_precios_finales_confirmados',
    ];

    public function up(): void
    {
        $p = DB::getTablePrefix();

        if (DB::getDriverName() === 'pgsql') {
            foreach (['neg_evidencias', 'neg_pagos_confirmados', 'neg_precios_finales_confirmados'] as $tabla) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$p}{$tabla}_bitacora ON {$p}{$tabla}");
            }
        }

        foreach (self::TABLAS as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }

    public function down(): void
    {
        $p = DB::getTablePrefix();

        Schema::create('neg_avances', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->unsignedBigInteger('secuencia')->default(0);
            $table->string('tipo', 10);
            $table->decimal('hectareas_ejecutadas', 12, 4)->nullable();
            $table->decimal('porcentaje', 5, 2)->nullable();
            $table->text('nota')->nullable();
            $table->text('motivo_correccion')->nullable();
            $table->dateTime('registrado_en');
            $table->foreignId('usuario_id')->nullable()->constrained('sec_user')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['solicitud_id', 'secuencia'], 'neg_avances_solicitud_index');
        });

        DB::statement("CREATE UNIQUE INDEX {$p}neg_avances_uuid_cliente_unico ON {$p}neg_avances (uuid_cliente) WHERE deleted_at IS NULL");
        DB::statement("CREATE UNIQUE INDEX {$p}neg_avances_inicio_unico ON {$p}neg_avances (solicitud_id) WHERE tipo = 'inicio' AND deleted_at IS NULL");

        Schema::create('neg_evidencias', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('avance_id')->nullable()->constrained('neg_avances')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->string('archivo', 255);
            $table->string('hash', 64);
            $table->unsignedInteger('bytes');
            $table->foreignId('usuario_id')->nullable()->constrained('sec_user')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['solicitud_id', 'id'], 'neg_evidencias_solicitud_index');
        });

        DB::statement("CREATE UNIQUE INDEX {$p}neg_evidencias_uuid_cliente_unico ON {$p}neg_evidencias (uuid_cliente) WHERE deleted_at IS NULL");

        Schema::create('neg_ubicaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->unique()->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->decimal('latitud', 10, 7);
            $table->decimal('longitud', 10, 7);
            $table->decimal('precision_m', 8, 1)->nullable();
            $table->dateTime('capturado_en');
            $table->timestamps();
        });

        Schema::create('neg_pagos_confirmados', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('confirmado_por_usuario_id')->constrained('sec_user')->restrictOnDelete();
            $table->decimal('monto', 14, 2);
            $table->string('metodo', 20)->nullable();
            $table->string('nota', 280)->nullable();
            $table->dateTime('confirmado_en');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement("CREATE UNIQUE INDEX {$p}neg_pagos_confirmados_solicitud_unico ON {$p}neg_pagos_confirmados (solicitud_id) WHERE deleted_at IS NULL");
        DB::statement("CREATE UNIQUE INDEX {$p}neg_pagos_confirmados_uuid_unico ON {$p}neg_pagos_confirmados (uuid_cliente) WHERE deleted_at IS NULL");

        Schema::create('neg_precios_finales_confirmados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('confirmado_por_usuario_id')->constrained('sec_user')->restrictOnDelete();
            $table->decimal('hectareas_ejecutadas', 12, 4);
            $table->decimal('precio_ha_acordado', 14, 4);
            $table->decimal('monto', 14, 2);
            $table->dateTime('confirmado_en');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement("CREATE UNIQUE INDEX {$p}neg_precios_finales_confirmados_solicitud_unico ON {$p}neg_precios_finales_confirmados (solicitud_id) WHERE deleted_at IS NULL");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE INDEX {$p}neg_evidencias_avance_idx ON {$p}neg_evidencias (avance_id) WHERE deleted_at IS NULL");

            foreach (['neg_evidencias', 'neg_pagos_confirmados', 'neg_precios_finales_confirmados'] as $tabla) {
                DB::unprepared("CREATE TRIGGER {$p}{$tabla}_bitacora AFTER INSERT OR UPDATE ON {$p}{$tabla} FOR EACH ROW EXECUTE FUNCTION {$p}plt_registrar_bitacora('{$p}')");
            }
        }
    }
};
