<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Dominio\ValorDeConfiguracion;
use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;

/**
 * Guarda las claves de un grupo de `/panel/configuracion` (tarea 78, HU-55).
 * Cada clave se guarda de forma independiente: el formulario de cada pestaña
 * (mapas/correo/integraciones) postea todas sus claves juntas, pero solo se
 * escriben las que traen un valor.
 *
 * Reglas (la otra mitad del corazón de la tarea, ver
 * {@see ListarConfiguracionPorGrupo}):
 * - `valor` vacío: se IGNORA, nunca borra lo que ya había. Para un secreto el
 *   `<input>` siempre llega vacío (nunca se prellena), y para cualquier clave
 *   "vacío" no distingue "no lo toqué" de "quiero borrarlo". Así se puede
 *   guardar una sola clave sin completar las demás.
 * - Borrar es otra acción: {@see eliminar()} pone `valor` en NULL de UNA clave
 *   (y la lectura cae al respaldo de `.env`/`config()`). Es el botón «Quitar»
 *   de cada campo, con su propia ruta y confirmación.
 * - Un valor enmascarado (un token) se pega en un área de texto: se le quitan
 *   los saltos de línea que pudo traer al copiarlo.
 * - Todo valor se guarda sin caracteres invisibles de formato ni espacios en los
 *   extremos ({@see ValorDeConfiguracion}), como el U+2069 que trae el Phone
 *   Number ID copiado de la web de Meta.
 */
final class GuardarConfiguracion
{
    /**
     * @param  array<string, ?string>  $valores  clave => valor tal como llegó del formulario
     */
    public function ejecutar(string $grupo, array $valores): void
    {
        $catalogo = collect((array) config('configuracion.claves'))->filter(
            fn (array $meta): bool => $meta['grupo'] === $grupo,
        );

        foreach ($catalogo as $clave => $meta) {
            $valor = $valores[$clave] ?? null;

            if ($valor !== null && (bool) ($meta['enmascarar'] ?? $meta['es_secreto'])) {
                $valor = str_replace(["\r", "\n"], '', $valor);
            }

            if ($valor === null) {
                continue;
            }

            $valor = ValorDeConfiguracion::limpiar($valor);

            if ($valor === '') {
                continue;
            }

            $fila = $this->fila($clave) ?? new Configuracion([
                'clave' => $clave,
                'grupo' => $grupo,
                'es_secreto' => (bool) $meta['es_secreto'],
            ]);

            $fila->valor = $valor;
            $fila->save();
        }
    }

    /** Quita el valor guardado de UNA clave: la lectura vuelve al respaldo del servidor. */
    public function eliminar(string $clave): void
    {
        $this->fila($clave)?->update(['valor' => null]);
    }

    private function fila(string $clave): ?Configuracion
    {
        return Configuracion::query()->where('clave', $clave)->first();
    }
}
