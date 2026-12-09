<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo;
use App\Dominios\Solicitudes\Dominio\Excepciones\CultivoInvalido;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * El catálogo de cultivos que el administrador mantiene desde el panel: listar con búsqueda,
 * crear, renombrar, activar o desactivar y eliminar (borrado lógico). La bitácora de cada
 * mutación la escribe el modelo ({@see Cultivo}); el nombre es único entre los no borrados sin
 * distinguir mayúsculas, y la garantía final es el índice parcial de la base.
 *
 * Es solo una lista de sugerencias para la app del cliente: ningún terreno ni solicitud
 * referencia un cultivo, así que desactivar o eliminar uno no afecta lo ya registrado.
 */
final class GestionarCultivos
{
    public const LARGO_MAXIMO = 80;

    /** @return LengthAwarePaginator<int, Cultivo> */
    public function listar(?string $busqueda, int $porPagina = 15, ?CategoriaDeCultivo $categoria = null): LengthAwarePaginator
    {
        $busqueda = $busqueda === null ? '' : mb_strtolower(trim($busqueda));

        return Cultivo::query()
            ->when($busqueda !== '', fn ($consulta) => $consulta->whereRaw('lower(nombre) like ?', ['%'.addcslashes($busqueda, '%_\\').'%']))
            ->when($categoria !== null, fn ($consulta) => $consulta->where('categoria', $categoria->value))
            ->orderByRaw('lower(nombre)')
            ->orderBy('id')
            ->paginate($porPagina)
            ->withQueryString();
    }

    /** @throws CultivoInvalido */
    public function crear(string $nombre, CategoriaDeCultivo $categoria = CategoriaDeCultivo::Cultivo): Cultivo
    {
        $nombre = $this->normalizar($nombre);

        return $this->guardando(function () use ($nombre, $categoria): Cultivo {
            $this->exigirNombreLibre($nombre, null);

            return Cultivo::query()->create(['nombre' => $nombre, 'categoria' => $categoria, 'activo' => true]);
        });
    }

    /** @throws CultivoInvalido */
    public function renombrar(Cultivo $cultivo, string $nombre, ?CategoriaDeCultivo $categoria = null): Cultivo
    {
        $nombre = $this->normalizar($nombre);

        return $this->guardando(function () use ($cultivo, $nombre, $categoria): Cultivo {
            $this->exigirNombreLibre($nombre, $cultivo->id);

            $cultivo->nombre = $nombre;
            if ($categoria !== null) {
                $cultivo->categoria = $categoria;
            }
            $cultivo->save();

            return $cultivo;
        });
    }

    /** Activa o desactiva el cultivo: uno inactivo deja de sugerirse en la app, pero se conserva. */
    public function cambiarActivo(Cultivo $cultivo, bool $activo): Cultivo
    {
        if ($cultivo->activo !== $activo) {
            $cultivo->activo = $activo;
            $cultivo->save();
        }

        return $cultivo;
    }

    /** Borrado lógico: libera el nombre y deja la fila con su historia en la bitácora. */
    public function eliminar(Cultivo $cultivo): void
    {
        $cultivo->delete();
    }

    private function normalizar(string $nombre): string
    {
        $nombre = trim((string) preg_replace('/\s+/u', ' ', $nombre));

        if ($nombre === '') {
            throw CultivoInvalido::nombreVacio();
        }

        if (mb_strlen($nombre) > self::LARGO_MAXIMO) {
            throw CultivoInvalido::nombreMuyLargo();
        }

        return $nombre;
    }

    private function exigirNombreLibre(string $nombre, ?int $propioId): void
    {
        $existe = Cultivo::query()
            ->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])
            ->when($propioId !== null, fn ($consulta) => $consulta->where('id', '!=', $propioId))
            ->exists();

        if ($existe) {
            throw CultivoInvalido::nombreRepetido();
        }
    }

    /**
     * La comprobación de arriba da el mensaje; el índice parcial es la garantía ante dos altas
     * simultáneas del mismo nombre, que se traduce al mismo error.
     *
     * @param  Closure(): Cultivo  $operacion
     */
    private function guardando(Closure $operacion): Cultivo
    {
        try {
            return DB::transaction($operacion);
        } catch (UniqueConstraintViolationException) {
            throw CultivoInvalido::nombreRepetido();
        }
    }
}
