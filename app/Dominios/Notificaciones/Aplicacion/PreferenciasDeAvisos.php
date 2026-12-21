<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Notificaciones\Contratos\PreferenciasDeCategorias;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\PreferenciaDeAvisos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Preferencias de push de la cuenta (ADR 0072): un interruptor general y uno por categoría de aviso. Apagar algo solo calla el
 * push; el aviso sigue en la campana. Sin fila guardada todo está encendido, y una categoría nueva nace encendida porque se
 * guardan solo las apagadas. El general apagado calla todo salvo las categorías críticas ({@see CategoriaDeAviso::ignoraElGeneral()}).
 */
final class PreferenciasDeAvisos implements PreferenciasDeCategorias
{
    private const string SILENCIO_DESDE = '22:00';

    private const string SILENCIO_HASTA = '06:00';

    /**
     * El catálogo de categorías del rol con el estado de cada una, tal como lo pinta la app.
     *
     * @return array{general: bool, silencio: array{activo: bool, desde: string, hasta: string, zona: string}, categorias: list<array{id: string, titulo: string, descripcion: string, activo: bool, ignora_general: bool}>}
     */
    public function de(int $usuarioId, string $rol): array
    {
        [$general, $apagadas] = $this->leer($usuarioId);

        return [
            'general' => $general,
            'silencio' => $this->silencio($usuarioId),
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
     * @param  array{activo?: bool, desde?: string, hasta?: string}  $silencio  horario de silencio; lo que no se envía conserva su valor
     * @return array{general: bool, silencio: array{activo: bool, desde: string, hasta: string, zona: string}, categorias: list<array{id: string, titulo: string, descripcion: string, activo: bool, ignora_general: bool}>}
     */
    public function guardar(int $usuarioId, string $rol, ?bool $general, array $categorias, array $silencio = []): array
    {
        DB::transaction(function () use ($usuarioId, $general, $categorias, $silencio): void {
            [$generalActual, $apagadas] = $this->leer($usuarioId);

            foreach ($categorias as $id => $encendida) {
                $apagadas = $encendida
                    ? array_values(array_diff($apagadas, [$id]))
                    : array_values(array_unique([...$apagadas, $id]));
            }

            $this->escribir($usuarioId, $general ?? $generalActual, $apagadas);

            if ($silencio !== []) {
                $this->escribirSilencio($usuarioId, $silencio);
            }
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

        // En silencio no suena nada salvo lo crítico; el aviso queda en la campana y en el registro (ADR 0099, B).
        if (! $categoria->ignoraElGeneral() && $this->enSilencio($usuarioId)) {
            return false;
        }

        return $general || $categoria->ignoraElGeneral();
    }

    /**
     * El horario de silencio guardado: apagado por defecto, de 22:00 a 06:00 hora de La Paz mientras no se elija otro.
     *
     * @return array{activo: bool, desde: string, hasta: string, zona: string}
     */
    public function silencio(int $usuarioId): array
    {
        $fila = PreferenciaDeAvisos::query()->firstOrNew(['usuario_id' => $usuarioId]);

        return [
            'activo' => (bool) $fila->silencio_activo,
            'desde' => substr($fila->silencio_desde ?? self::SILENCIO_DESDE, 0, 5),
            'hasta' => substr($fila->silencio_hasta ?? self::SILENCIO_HASTA, 0, 5),
            'zona' => self::zona(),
        ];
    }

    /** ¿Esta cuenta está en su horario de silencio ahora (o en `$ahora`)? Cruza la medianoche si `desde` es mayor que `hasta`. */
    public function enSilencio(int $usuarioId, ?Carbon $ahora = null): bool
    {
        $silencio = $this->silencio($usuarioId);

        if (! $silencio['activo']) {
            return false;
        }

        $hora = ($ahora ?? Carbon::now())->copy()->setTimezone(self::zona())->format('H:i');

        return $silencio['desde'] < $silencio['hasta']
            ? $hora >= $silencio['desde'] && $hora < $silencio['hasta']
            : $hora >= $silencio['desde'] || $hora < $silencio['hasta'];
    }

    public static function zona(): string
    {
        return (string) config('penalizaciones.zona_horaria', 'America/La_Paz');
    }

    /** @param  array{activo?: bool, desde?: string, hasta?: string}  $silencio */
    private function escribirSilencio(int $usuarioId, array $silencio): void
    {
        $actual = $this->silencio($usuarioId);

        PreferenciaDeAvisos::query()->updateOrCreate(['usuario_id' => $usuarioId], [
            'silencio_activo' => $silencio['activo'] ?? $actual['activo'],
            'silencio_desde' => $silencio['desde'] ?? $actual['desde'],
            'silencio_hasta' => $silencio['hasta'] ?? $actual['hasta'],
        ]);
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

        return [$fila->general, array_map('strval', $fila->categorias_apagadas ?? [])];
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
