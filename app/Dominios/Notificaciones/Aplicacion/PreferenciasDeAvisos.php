<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Notificaciones\Contratos\PreferenciasDeCategorias;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\PreferenciaDeAvisos;
use Illuminate\Support\Facades\DB;

/**
 * Preferencias de push de la cuenta (ADR 0071): un interruptor general y uno por categoría de aviso. Apagar algo solo calla el
 * push; el aviso sigue en la campana. Sin fila guardada todo está encendido, y una categoría nueva nace encendida porque se
 * guardan solo las apagadas. El general apagado calla todo salvo las categorías críticas ({@see CategoriaDeAviso::ignoraElGeneral()}).
 */
final class PreferenciasDeAvisos implements PreferenciasDeCategorias
{
    /**
     * El catálogo de categorías del rol con el estado de cada una, tal como lo pinta la app.
     *
     * @return array{general: bool, categorias: list<array{id: string, titulo: string, descripcion: string, activo: bool, ignora_general: bool}>}
     */
    public function de(int $usuarioId, string $rol): array
    {
        [$general, $apagadas] = $this->leer($usuarioId);

        return [
            'general' => $general,
            'categorias' => array_map(fn (CategoriaDeAviso $categoria): array => [
                'id' => $categoria->value,
                'titulo' => __($categoria->claveDeTitulo()),
                'descripcion' => __($categoria->claveDeDescripcion()),
                'activo' => ! in_array($categoria->value, $apagadas, true),
                'ignora_general' => $categoria->ignoraElGeneral(),
            ], CategoriaDeAviso::delRol($rol)),
        ];
    }

    /**
     * Guarda lo recibido; lo que no se envía conserva su valor. Las categorías deben ser del rol (el controlador lo valida).
     *
     * @param  array<string, bool>  $categorias  `id => encendida`
     * @return array{general: bool, categorias: list<array{id: string, titulo: string, descripcion: string, activo: bool, ignora_general: bool}>}
     */
    public function guardar(int $usuarioId, string $rol, ?bool $general, array $categorias): array
    {
        DB::transaction(function () use ($usuarioId, $general, $categorias): void {
            [$generalActual, $apagadas] = $this->leer($usuarioId);

            foreach ($categorias as $id => $encendida) {
                $apagadas = $encendida
                    ? array_values(array_diff($apagadas, [$id]))
                    : array_values(array_unique([...$apagadas, $id]));
            }

            $this->escribir($usuarioId, $general ?? $generalActual, $apagadas);
        });

        return $this->de($usuarioId, $rol);
    }

    /** ¿Sale el push de este tipo de aviso a esta cuenta? Lo decide el interruptor general y el de su categoría. */
    public function permitePush(int $usuarioId, TipoNotificacion $tipo): bool
    {
        $categoria = CategoriaDeAviso::deTipo($tipo);
        [$general, $apagadas] = $this->leer($usuarioId);

        if (in_array($categoria->value, $apagadas, true)) {
            return false;
        }

        return $general || $categoria->ignoraElGeneral();
    }

    public function categoriaEncendida(int $usuarioId, string $categoria): bool
    {
        return ! in_array($categoria, $this->leer($usuarioId)[1], true);
    }

    public function fijarCategoria(int $usuarioId, string $categoria, bool $encendida): void
    {
        $this->guardar($usuarioId, CategoriaDeAviso::ROL_OPERADOR, null, [$categoria => $encendida]);
    }

    /** @return array{0: bool, 1: list<string>} el general y las categorías apagadas */
    private function leer(int $usuarioId): array
    {
        $fila = PreferenciaDeAvisos::query()->where('usuario_id', $usuarioId)->first();

        if ($fila === null) {
            return [true, []];
        }

        return [$fila->general, array_values(array_map('strval', $fila->categorias_apagadas ?? []))];
    }

    /** @param  list<string>  $apagadas */
    private function escribir(int $usuarioId, bool $general, array $apagadas): void
    {
        PreferenciaDeAvisos::query()->updateOrCreate(
            ['usuario_id' => $usuarioId],
            ['general' => $general, 'categorias_apagadas' => $apagadas === [] ? null : $apagadas],
        );
    }
}
