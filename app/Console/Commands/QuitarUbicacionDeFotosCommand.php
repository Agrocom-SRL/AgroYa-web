<?php

namespace App\Console\Commands;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\DetectorDeUbicacion;
use App\Dominios\Compartido\Aplicacion\Medios\GeneradorDeDerivados;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Quita la ubicación de las fotos guardadas antes del ADR 0107 (dron, terreno, avance, chat, soporte y perfil). Sin
 * `--aplicar` solo cuenta. No toca los documentos de identidad. Se corre a mano una vez, con un respaldo de los archivos
 * hecho antes (`docs/seguridad/despliegue.md`): no está programado.
 *
 * Una foto a la vez y en un orden que nunca la pierde: escribe la copia limpia con OTRO nombre, la relee y la comprueba,
 * genera sus derivados, cambia la ruta en la base y recién entonces borra el original. Cortado en cualquier punto, volver
 * a correrlo retoma: una fila sin cambiar se procesa de nuevo sobre la misma copia, y un original que quedó sin borrar se
 * reconoce por el nombre de su copia. Escribe tablas de varios módulos porque es mantenimiento de la plataforma, como
 * {@see LimpiarBaseCommand}.
 */
final class QuitarUbicacionDeFotosCommand extends Command
{
    /** Lo que se agrega al nombre de la copia limpia: `ab12….jpg` pasa a `ab12…-limpia.jpg`. */
    private const string MARCA = '-limpia';

    /**
     * Las filas borradas también cuentan: al quitar una foto del dron o del terreno su archivo sigue en el disco.
     *
     * @var array<string, array{tabla: string, ruta: string, hash?: string, bytes?: string, mime?: string, derivados?: false}>
     */
    private const array FUENTES = [
        'dron' => ['tabla' => 'flo_dron_fotos', 'ruta' => 'archivo'],
        'terreno' => ['tabla' => 'sol_terreno_fotos', 'ruta' => 'archivo', 'hash' => 'hash', 'bytes' => 'bytes'],
        'avance' => ['tabla' => 'sol_solicitud_avances', 'ruta' => 'archivo', 'hash' => 'hash', 'bytes' => 'bytes'],
        'chat' => ['tabla' => 'neg_mensajes', 'ruta' => 'archivo', 'hash' => 'hash', 'bytes' => 'bytes'],
        'soporte' => ['tabla' => 'sop_adjuntos', 'ruta' => 'archivo', 'bytes' => 'peso', 'mime' => 'mime'],
        'perfil' => ['tabla' => 'sec_usuarios', 'ruta' => 'foto_perfil_ref', 'derivados' => false],
    ];

    protected $signature = 'medios:quitar-ubicacion
        {--aplicar : Limpia las fotos; sin esta opción solo las cuenta y no escribe nada}
        {--tipo= : Solo uno: dron, terreno, avance, chat, soporte o perfil}
        {--limite=0 : Máximo de fotos a limpiar en esta corrida (0 = todas)}
        {--force : No pide confirmación}';

    protected $description = 'Cuenta las fotos guardadas que llevan ubicación y, con --aplicar, se la quita (no toca los documentos de identidad)';

    public function handle(AlmacenDeMedios $almacen, GeneradorDeDerivados $generador): int
    {
        $tipo = $this->option('tipo');

        if ($tipo !== null && ! array_key_exists((string) $tipo, self::FUENTES)) {
            $this->error('Tipo desconocido. Usa: '.implode(', ', array_keys(self::FUENTES)).'.');

            return self::INVALID;
        }

        $aplicar = (bool) $this->option('aplicar');

        if ($aplicar && ! $this->option('force') && ! $this->confirm('¿Ya respaldaste los archivos? El original con ubicación se borra y no se puede recuperar sin ese respaldo.')) {
            $this->warn('No se cambió nada.');

            return self::FAILURE;
        }

        $limite = max(0, (int) $this->option('limite'));
        $limpias = 0;
        $fallidas = 0;
        $filas = [];

        foreach (self::FUENTES as $nombre => $fuente) {
            if (($tipo !== null && $tipo !== $nombre) || ! Schema::hasTable($fuente['tabla'])) {
                continue;
            }

            $conteo = ['revisadas' => 0, 'ubicacion' => 0, 'limpias' => 0, 'sobrantes' => 0, 'faltan' => 0, 'fallidas' => 0];
            $consulta = DB::table($fuente['tabla'])->select(['id', $fuente['ruta'].' as ruta'])->whereNotNull($fuente['ruta'])->where($fuente['ruta'], '!=', '');

            foreach ($consulta->lazyById(200) as $fila) {
                $conteo['revisadas']++;

                try {
                    $this->procesar($almacen, $generador, $fuente, (int) $fila->id, (string) $fila->ruta, $aplicar && ($limite === 0 || $limpias < $limite), $conteo, $limpias);
                } catch (Throwable $falla) {
                    // La ruta no va a la consola ni al log: basta el id para encontrarla.
                    report($falla);
                    $conteo['fallidas']++;
                    $this->warn("{$nombre} {$fila->id}: no se pudo procesar (".$falla::class.'). Conserva su original.');
                }
            }

            $fallidas += $conteo['fallidas'];
            $filas[] = [$nombre, ...array_values($conteo)];
        }

        $this->table(['Tipo', 'Revisadas', 'Con ubicación', 'Limpiadas', 'Originales sobrantes', 'Sin archivo', 'Con error'], $filas);

        if (! $aplicar) {
            $this->info('Simulación: no se cambió nada. Haz un respaldo de los archivos y agrega --aplicar para limpiarlas.');
        }

        return $fallidas === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array{tabla: string, ruta: string, hash?: string, bytes?: string, mime?: string, derivados?: false}  $fuente
     * @param  array{revisadas: int, ubicacion: int, limpias: int, sobrantes: int, faltan: int, fallidas: int}  $conteo
     */
    private function procesar(AlmacenDeMedios $almacen, GeneradorDeDerivados $generador, array $fuente, int $id, string $guardada, bool $aplicar, array &$conteo, int &$limpias): void
    {
        $ruta = AlmacenDeMedios::normalizar($guardada);

        if ($ruta === null || ! $almacen->existe($ruta)) {
            $conteo['faltan']++;

            return;
        }

        $this->retirarSobrantes($almacen, $fuente, $ruta, $aplicar, $conteo);

        $contenido = (string) $almacen->disco()->get($ruta);

        if (! DetectorDeUbicacion::lleva($contenido)) {
            return;
        }

        $conteo['ubicacion']++;

        if (! $aplicar) {
            return;
        }

        $limpia = $generador->contenidoSinMetadatos($contenido, pathinfo($ruta, PATHINFO_EXTENSION));

        if ($limpia === null) {
            $conteo['fallidas']++;
            $this->warn("{$fuente['tabla']} {$id}: este servidor no puede leer la foto. Conserva su original.");

            return;
        }

        [$bytes, $extension] = $limpia;
        $nueva = self::base($ruta).self::MARCA.'.'.$extension;

        // La copia se relee del disco: un disco lleno o una escritura a medias no pueden costar el original.
        if (! $almacen->disco()->put($nueva, $bytes) || $almacen->disco()->get($nueva) !== $bytes
            || @getimagesizefromstring($bytes) === false || DetectorDeUbicacion::lleva($bytes)) {
            $almacen->borrar($nueva);
            $conteo['fallidas']++;
            $this->warn("{$fuente['tabla']} {$id}: la copia limpia no quedó bien. Conserva su original.");

            return;
        }

        if ($fuente['derivados'] ?? true) {
            $generador->generar($nueva, forzar: true);
        }

        $cambios = [$fuente['ruta'] => $nueva];

        if (isset($fuente['hash'])) {
            $cambios[$fuente['hash']] = hash('sha256', $bytes);
        }

        if (isset($fuente['bytes'])) {
            $cambios[$fuente['bytes']] = strlen($bytes);
        }

        if (isset($fuente['mime'])) {
            $cambios[$fuente['mime']] = $almacen->mime($nueva) ?? 'image/'.($extension === 'jpg' ? 'jpeg' : $extension);
        }

        // Solo si la fila sigue apuntando al original: pudo cambiar o borrarse mientras se limpiaba.
        if (DB::table($fuente['tabla'])->where('id', $id)->where($fuente['ruta'], $guardada)->update($cambios) === 0) {
            $almacen->borrar($nueva);

            return;
        }

        $conteo['limpias']++;
        $limpias++;
        $this->borrarOriginal($almacen, $fuente, $ruta);
    }

    /**
     * El original de una foto ya limpiada que quedó en el disco porque la corrida se cortó antes de borrarlo.
     *
     * @param  array{tabla: string, ruta: string, hash?: string, bytes?: string, mime?: string, derivados?: false}  $fuente
     * @param  array{revisadas: int, ubicacion: int, limpias: int, sobrantes: int, faltan: int, fallidas: int}  $conteo
     */
    private function retirarSobrantes(AlmacenDeMedios $almacen, array $fuente, string $ruta, bool $aplicar, array &$conteo): void
    {
        $base = self::base($ruta);

        if (! str_ends_with($base, self::MARCA)) {
            return;
        }

        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif', 'avif'] as $extension) {
            $original = substr($base, 0, -strlen(self::MARCA)).'.'.$extension;

            if ($almacen->existe($original)) {
                $conteo['sobrantes']++;

                if ($aplicar) {
                    $this->borrarOriginal($almacen, $fuente, $original);
                }
            }
        }
    }

    /** @param  array{tabla: string, ruta: string, hash?: string, bytes?: string, mime?: string, derivados?: false}  $fuente */
    private function borrarOriginal(AlmacenDeMedios $almacen, array $fuente, string $ruta): void
    {
        if (DB::table($fuente['tabla'])->where($fuente['ruta'], $ruta)->exists()) {
            return;
        }

        $almacen->borrar($ruta);

        if ($almacen->existe($ruta)) {
            $this->warn("{$fuente['tabla']}: un original no se pudo borrar del disco. Vuelve a correr el comando.");
        }
    }

    private static function base(string $ruta): string
    {
        return substr($ruta, 0, -strlen('.'.pathinfo($ruta, PATHINFO_EXTENSION)));
    }
}
