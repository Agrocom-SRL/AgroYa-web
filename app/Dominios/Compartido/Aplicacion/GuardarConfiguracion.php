<?php

namespace App\Dominios\Compartido\Aplicacion;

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
 * - `borrar[$clave]`: únicamente esto pone `valor` en NULL (y la lectura cae
 *   al respaldo de `.env`/`config()`). Es la opción explícita "Eliminar".
 */
final class GuardarConfiguracion
{
    /**
     * @param  array<string, ?string>  $valores  clave => valor tal como llegó del formulario
     * @param  array<string, bool>  $borrar  clave => true si se marcó "Borrar"
     */
    public function ejecutar(string $grupo, array $valores, array $borrar): void
    {
        $catalogo = collect((array) config('configuracion.claves'))->filter(
            fn (array $meta): bool => $meta['grupo'] === $grupo,
        );

        foreach ($catalogo as $clave => $meta) {
            if ($borrar[$clave] ?? false) {
                $this->fila($clave)?->update(['valor' => null]);

                continue;
            }

            $valor = $valores[$clave] ?? null;

            if ($valor === null || trim($valor) === '') {
                continue;
            }

            $fila = $this->fila($clave) ?? new Configuracion([
                'clave' => $clave,
                'grupo' => $grupo,
                'es_secreto' => (bool) $meta['es_secreto'],
            ]);

            $fila->valor = trim($valor);
            $fila->save();
        }
    }

    private function fila(string $clave): ?Configuracion
    {
        return Configuracion::query()->where('clave', $clave)->first();
    }
}
