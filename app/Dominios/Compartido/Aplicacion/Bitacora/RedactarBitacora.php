<?php

namespace App\Dominios\Compartido\Aplicacion\Bitacora;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Redacta los valores personales que la bitácora copió de una cuenta eliminada (ADR 0047, punto 6, e invariante 9): quién,
 * cuándo, entidad y acción se conservan; los valores de antes y después pasan a «[eliminado]». Va por consulta directa,
 * sin el modelo, para no dejar otra fila con los valores que se quieren borrar. Es idempotente.
 *
 * - {@see self::registros()}: las filas de unos registros concretos (la cuenta, la persona, la ficha del cliente), aunque
 *   las haya escrito otra persona o el registro público sin sesión.
 * - {@see self::delActor()}: las filas que escribió la cuenta sobre cualquier tabla.
 *
 * En los dos casos se redactan solo las claves de identidad, contacto o texto libre ({@see self::CLAVES_PERSONALES}): un
 * precio, un estado o una fecha no son datos personales y siguen sirviendo a la auditoría.
 */
final class RedactarBitacora
{
    public const string REDACTADO = '[eliminado]';

    /** Claves de la bitácora que llevan identidad, contacto o texto libre escrito por una persona. */
    public const array CLAVES_PERSONALES = [
        'name', 'username', 'email', 'telefono', 'password', 'remember_token',
        'nombres', 'apellidos', 'documento_numero', 'documento_identidad', 'fecha_nacimiento',
        'razon_social', 'empresa', 'nombre_comercial', 'documento_fiscal', 'direccion', 'nombre', 'celular',
        'foto_perfil_ref', 'archivo', 'archivo_ref', 'nombre_original', 'uuid_dispositivo',
        'texto', 'detalle', 'asunto', 'comentario', 'motivo', 'nota', 'observaciones', 'detalle_hectareas',
        'motivo_cancelacion', 'motivo_rescision', 'verificada_por_oficina_motivo',
        'geometria', 'referencias_acceso', 'colindantes_sensibles', 'municipio', 'comunidad', 'ubicacion',
    ];

    private const int LOTE = 500;

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $claves  por defecto, las de {@see self::CLAVES_PERSONALES}.
     * @return int filas redactadas
     */
    public function registros(string $tabla, array $ids, array $claves = self::CLAVES_PERSONALES): int
    {
        if ($ids === []) {
            return 0;
        }

        return $this->redactar(DB::table('plt_bitacoras')->where('tabla', $tabla)->whereIn('registro_id', $ids), $claves);
    }

    /** @return int filas redactadas */
    public function delActor(int $usuarioId): int
    {
        return $this->redactar(DB::table('plt_bitacoras')->where('usuario_id', $usuarioId), self::CLAVES_PERSONALES);
    }

    /** @param  list<string>  $claves */
    private function redactar(Builder $consulta, array $claves): int
    {
        $redactadas = 0;

        $consulta->select(['id', 'antes', 'despues'])->chunkById(self::LOTE, function ($filas) use ($claves, &$redactadas): void {
            foreach ($filas as $fila) {
                $antes = self::limpiar($fila->antes, $claves);
                $despues = self::limpiar($fila->despues, $claves);

                if ($antes === $fila->antes && $despues === $fila->despues) {
                    continue;
                }

                DB::table('plt_bitacoras')->where('id', $fila->id)->update(['antes' => $antes, 'despues' => $despues]);
                $redactadas++;
            }
        });

        return $redactadas;
    }

    /**
     * El JSON con los valores de las claves pedidas reemplazados, o el mismo texto si no había nada que redactar.
     *
     * @param  list<string>  $claves
     */
    private static function limpiar(?string $json, array $claves): ?string
    {
        if ($json === null) {
            return null;
        }

        $valores = json_decode($json, true);

        if (! is_array($valores)) {
            return $json;
        }

        $cambio = false;

        foreach ($valores as $clave => $valor) {
            if ($valor === null || $valor === self::REDACTADO || ! in_array($clave, $claves, true)) {
                continue;
            }

            $valores[$clave] = self::REDACTADO;
            $cambio = true;
        }

        return $cambio ? (string) json_encode($valores, JSON_UNESCAPED_UNICODE) : $json;
    }
}
