<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes y operadores son solo personas (ADR 0115): `razon_social` pasa a `nombre` y se rellena con el nombre de la
 * persona de la cuenta y, si falta, con el de la cuenta. El proveedor `propio` conserva el suyo (es la titular), igual que
 * las fichas anonimizadas. Reentrante. Sin `up` en la bitácora: es una copia derivada, no una decisión de alguien.
 * `down()` devuelve el nombre de la columna; los valores anteriores no vuelven.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'razon_social')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('razon_social', 'nombre'));
            }
        }

        // ANTES de pisar la ficha: mientras los valores sigan ahí, un corte se puede repetir entero.
        $this->limpiarCopias($this->valoresDeEmpresa());

        $this->rellenar('sol_clientes', 'usuario_id');
        $this->rellenar('prv_proveedores', 'usuario_titular_id');
    }

    public function down(): void
    {
        foreach (['sol_clientes', 'prv_proveedores'] as $tabla) {
            if (Schema::hasColumn($tabla, 'nombre')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('nombre', 'razon_social'));
            }
        }
    }

    /**
     * Razón social, empresa y documento fiscal que hoy guardan los usuarios (nunca los de `propio` ni los de la titular).
     * Una razón social que es el nombre de la persona no es un dato de empresa; los muy cortos no se buscan por texto.
     *
     * @return list<string>
     */
    private function valoresDeEmpresa(): array
    {
        $valores = [];

        foreach (['sol_clientes' => 'usuario_id', 'prv_proveedores' => 'usuario_titular_id'] as $tabla => $columnaDeCuenta) {
            if (! Schema::hasTable($tabla) || ! Schema::hasTable('sec_usuarios') || ! Schema::hasTable('sec_personas')) {
                continue;
            }

            foreach (DB::table($tabla)->when($tabla === 'prv_proveedores', fn ($q) => $q->where('tipo', '!=', 'propio'))->get() as $fila) {
                $cuenta = DB::table('sec_usuarios')->where('id', $fila->{$columnaDeCuenta})->first(['name', 'persona_id']);
                $persona = $cuenta?->persona_id === null ? null : DB::table('sec_personas')->where('id', $cuenta->persona_id)->first(['nombres', 'apellidos']);
                $nombres = [$persona === null ? '' : trim($persona->nombres.' '.$persona->apellidos), __('seguridad.eliminacion.nombre_anonimo')];
                // Sin persona, el nombre de la cuenta es el de quien la usa.
                if ($nombres[0] === '') {
                    $nombres[] = trim((string) $cuenta?->name);
                }

                if (! in_array($fila->nombre, $nombres, true)) {
                    $valores[] = $fila->nombre;
                }

                $valores[] = $fila->empresa ?? null;
                $valores[] = $fila->documento_fiscal ?? null;
            }
        }

        $titular = Schema::hasTable('sec_datos_empresa') ? array_values((array) DB::table('sec_datos_empresa')->first()) : [];
        $titular[] = Schema::hasTable('prv_proveedores') ? DB::table('prv_proveedores')->where('tipo', 'propio')->value('nombre') : null;

        return array_values(array_unique(array_filter(
            $valores,
            static fn ($valor): bool => is_string($valor) && mb_strlen(trim($valor)) >= 4 && ! in_array($valor, $titular, true),
        )));
    }

    /**
     * Borra esos valores de las copias que genera el sistema: avisos, correos al administrador, bitácora, colas y caché.
     * El texto libre que escribió una persona (chat, soporte) no se toca.
     *
     * @param  list<string>  $valores
     */
    private function limpiarCopias(array $valores): void
    {
        if (Schema::hasTable('cache')) {
            DB::table('cache')->delete();
        }

        if ($valores === []) {
            return;
        }

        // Tal cual y como quedan dentro de un JSON (con y sin escapar los acentos).
        $formas = [];
        foreach ($valores as $valor) {
            array_push($formas, $valor, substr((string) json_encode($valor), 1, -1), substr((string) json_encode($valor, JSON_UNESCAPED_UNICODE), 1, -1));
        }
        usort($formas, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $formas = array_values(array_unique($formas));

        foreach (['ntf_notificaciones', 'ntf_correos_administrador', 'plt_bitacoras'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }

            DB::table($tabla)->orderBy('id')->chunkById(500, function ($filas) use ($tabla, $formas): void {
                foreach ($filas as $fila) {
                    $cambios = [];
                    foreach ((array) $fila as $columna => $texto) {
                        if (is_string($texto) && ($limpio = str_replace($formas, '[eliminado]', $texto)) !== $texto) {
                            $cambios[$columna] = $limpio;
                        }
                    }

                    if ($cambios !== []) {
                        DB::table($tabla)->where('id', $fila->id)->update($cambios);
                    }
                }
            });
        }

        // Un trabajo en cola va serializado: no se puede recortar por texto, se descarta.
        foreach (['jobs', 'failed_jobs'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }

            DB::table($tabla)->orderBy('id')->chunkById(500, function ($filas) use ($tabla, $formas): void {
                foreach ($filas as $fila) {
                    $texto = $fila->payload.($fila->exception ?? '');

                    if (str_replace($formas, '', $texto) !== $texto) {
                        DB::table($tabla)->where('id', $fila->id)->delete();
                    }
                }
            });
        }
    }

    private function rellenar(string $tabla, string $columnaDeCuenta): void
    {
        if (! Schema::hasTable($tabla) || ! Schema::hasTable('sec_usuarios') || ! Schema::hasTable('sec_personas') || ! Schema::hasTable('prv_operadores')) {
            return;
        }

        DB::table($tabla)
            ->when($tabla === 'prv_proveedores', fn ($q) => $q->where('tipo', '!=', 'propio'))
            ->where('nombre', '!=', __('seguridad.eliminacion.nombre_anonimo'))
            ->orderBy('id')
            ->chunkById(200, function ($filas) use ($tabla, $columnaDeCuenta): void {
                foreach ($filas as $fila) {
                    $cuentaId = $fila->{$columnaDeCuenta};

                    // Proveedor sin titular (una empresa cargada a mano): la persona de su primer operador.
                    if ($cuentaId === null && $tabla === 'prv_proveedores') {
                        $cuentaId = DB::table('prv_operadores')->where('proveedor_id', $fila->id)->whereNull('deleted_at')->orderBy('id')->value('usuario_id');
                    }

                    if ($cuentaId === null) {
                        continue;
                    }

                    $cuenta = DB::table('sec_usuarios')->where('id', $cuentaId)->first(['name', 'persona_id']);
                    $persona = $cuenta?->persona_id === null ? null : DB::table('sec_personas')->where('id', $cuenta->persona_id)->first(['nombres', 'apellidos']);
                    $nombre = $persona === null ? '' : trim($persona->nombres.' '.$persona->apellidos);
                    $nombre = $nombre !== '' ? $nombre : trim((string) $cuenta?->name);

                    if ($nombre !== '') {
                        DB::table($tabla)->where('id', $fila->id)->update(['nombre' => mb_substr($nombre, 0, 150)]);
                    }
                }
            });
    }
};
