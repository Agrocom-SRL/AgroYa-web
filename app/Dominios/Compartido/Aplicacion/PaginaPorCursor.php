<?php

namespace App\Dominios\Compartido\Aplicacion;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Paginación por cursor opaco de las listas de la API (`cursor` y `limite`, 20 por defecto y 50 como
 * máximo). Dos modos con la misma forma de respuesta (`siguiente_cursor`, nulo al llegar al final):
 *
 * - {@see self::deConsulta()}: por llave (columna de orden + `id` como desempate), sin repetir ni
 *   saltar filas aunque lleguen o se borren otras mientras la persona hace scroll.
 * - {@see self::deLista()}: sobre una lista ya ordenada en memoria (el comparador, que se arma y
 *   ordena en el servidor); el cursor recuerda el último `id` entregado.
 *
 * Compatibilidad: quien no manda ni `cursor` ni `limite` ({@see self::pedida()}) recibe la lista
 * completa de siempre, para no romper las apps instaladas.
 */
final class PaginaPorCursor
{
    public const int LIMITE_POR_DEFECTO = 20;

    public const int LIMITE_MAXIMO = 50;

    /** @return array<string, list<string>> reglas de validación de los dos parámetros */
    public static function reglas(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:512'],
            'limite' => ['nullable', 'integer', 'min:1', 'max:'.self::LIMITE_MAXIMO],
        ];
    }

    /** @param  array<string, mixed>  $consulta  los parámetros de la query */
    public static function pedida(array $consulta): bool
    {
        return ($consulta['cursor'] ?? null) !== null || ($consulta['limite'] ?? null) !== null;
    }

    /** @param  array<string, mixed>  $consulta */
    public static function limite(array $consulta): int
    {
        $limite = (int) ($consulta['limite'] ?? self::LIMITE_POR_DEFECTO);

        return max(1, min($limite, self::LIMITE_MAXIMO));
    }

    /** @param  list<int|string|null>  $clave */
    public static function codificar(array $clave): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($clave)), '+/', '-_'), '=');
    }

    /**
     * @return list<mixed>|null nulo si no hay cursor
     *
     * @throws ValidationException si el cursor no es uno que entregó este servidor
     */
    public static function decodificar(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $crudo = base64_decode(strtr($cursor, '-_', '+/'), true);
        $clave = $crudo === false ? null : json_decode($crudo, true);

        if (! is_array($clave) || ! array_is_list($clave) || $clave === []) {
            throw ValidationException::withMessages(['cursor' => __('validation.cursor_invalido')]);
        }

        return $clave;
    }

    /**
     * Una página de `$consulta` (ya acotada al alcance de la cuenta) ordenada por `$columna` y `id`.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $consulta
     * @return array{filas: list<TModel>, siguiente_cursor: string|null}
     */
    public static function deConsulta(Builder $consulta, string $columna, bool $descendente, int $limite, ?string $cursor): array
    {
        $clave = self::decodificar($cursor);
        $sentido = $descendente ? 'desc' : 'asc';
        $operador = $descendente ? '<' : '>';

        if ($clave !== null) {
            if (count($clave) !== 2) {
                throw ValidationException::withMessages(['cursor' => __('validation.cursor_invalido')]);
            }
            [$valor, $id] = $clave;

            $consulta->where(fn ($q) => $columna === 'id'
                ? $q->where('id', $operador, (int) $id)
                : $q->where($columna, $operador, $valor)
                    ->orWhere(fn ($iguales) => $iguales->where($columna, $valor)->where('id', $operador, (int) $id)));
        }

        if ($columna !== 'id') {
            $consulta->orderBy($columna, $sentido);
        }
        $filas = $consulta->orderBy('id', $sentido)->limit($limite + 1)->get()->all();

        $siguiente = null;
        if (count($filas) > $limite) {
            $filas = array_slice($filas, 0, $limite);
            $ultima = $filas[$limite - 1];
            $siguiente = self::codificar([$columna === 'id' ? $ultima->getKey() : $ultima->getRawOriginal($columna), $ultima->getKey()]);
        }

        return ['filas' => $filas, 'siguiente_cursor' => $siguiente];
    }

    /**
     * Una página de una lista ya ordenada. Retoma después del último `id` entregado; si esa fila ya
     * no está, desde la posición en que iba.
     *
     * @template TFila of array<string, mixed>|object
     *
     * @param  list<TFila>  $lista
     * @param  callable(TFila): int  $idDe
     * @return array{filas: list<TFila>, siguiente_cursor: string|null}
     */
    public static function deLista(array $lista, callable $idDe, int $limite, ?string $cursor): array
    {
        $clave = self::decodificar($cursor);
        $desde = 0;

        if ($clave !== null) {
            if (count($clave) !== 2) {
                throw ValidationException::withMessages(['cursor' => __('validation.cursor_invalido')]);
            }
            [$posicion, $ultimoId] = $clave;
            $desde = max(0, (int) $posicion);

            foreach ($lista as $indice => $fila) {
                if ($idDe($fila) === (int) $ultimoId) {
                    $desde = $indice + 1;
                    break;
                }
            }
        }

        $filas = array_slice($lista, $desde, $limite);
        $hayMas = $desde + $limite < count($lista);
        $siguiente = $hayMas && $filas !== [] ? self::codificar([$desde + count($filas), $idDe($filas[count($filas) - 1])]) : null;

        return ['filas' => $filas, 'siguiente_cursor' => $siguiente];
    }
}
