<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\CanalesDeAvisoDeCuenta;
use App\Dominios\Seguridad\Dominio\TemaPreferencia;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUserPreferencia;
use Illuminate\Database\QueryException;

/**
 * Tema, idioma y canales del aviso (sonido y vibración) de la app de la cuenta, guardados en el servidor
 * (`sec_usuario_preferencias`, ADR 0099 §C y punto 5 bis, decisión del dueño noche del 2026-12-21) para que la cuenta los
 * encuentre en cualquier teléfono. El tema es `claro` u `oscuro`, igual que en el panel; sin nada guardado rige `claro`,
 * el idioma `es` y los dos canales `true`. Cada cuenta lee y escribe solo lo suyo: el usuario sale del token, nunca del
 * request.
 *
 * `canales` es un objeto, no dos booleanos sueltos en columnas propias, para que una categoría de sonido por tipo de
 * aviso (oferta, rescisión, mensaje) se sume después sin migración (ADR 0072 ya tiene esas categorías en
 * `/api/preferencias/avisos`; esto no las repite).
 */
final class PreferenciasDeApp implements CanalesDeAvisoDeCuenta
{
    public function __construct(private readonly ActualizarPreferenciaUsuario $actualizar) {}

    /** @return array{tema: string, idioma: string, canales: array{sonido: bool, vibracion: bool}} */
    public function de(int $usuarioId): array
    {
        $preferencia = SecUserPreferencia::query()->where('usuario_id', $usuarioId)->first();

        return [
            'tema' => ($preferencia->tema ?? TemaPreferencia::Claro)->value,
            'idioma' => (string) ($preferencia->idioma ?? 'es'),
            'canales' => $this->canalesDe($preferencia),
        ];
    }

    /**
     * {@see CanalesDeAvisoDeCuenta}: lo que lee `ArmarPush` de otro módulo, sin tema ni idioma.
     *
     * Un fallo al leer los canales (la fila, incluso la tabla) nunca debe impedir el envío del aviso: se
     * trata igual que «sin preferencias guardadas» y los dos canales quedan en `true`.
     */
    public function canales(int $usuarioId): array
    {
        try {
            $preferencia = SecUserPreferencia::query()->where('usuario_id', $usuarioId)->first();
        } catch (QueryException) {
            return ['sonido' => true, 'vibracion' => true];
        }

        return $this->canalesDe($preferencia);
    }

    /**
     * Guarda lo recibido; lo que no se envía conserva su valor. `$canales` es parcial: `sonido` y/o `vibracion`.
     *
     * @param  array{sonido?: bool, vibracion?: bool}|null  $canales
     * @return array{tema: string, idioma: string, canales: array{sonido: bool, vibracion: bool}}
     */
    public function guardar(int $usuarioId, ?TemaPreferencia $tema, ?string $idioma, ?array $canales = null): array
    {
        $actual = $this->de($usuarioId);

        $this->actualizar->ejecutar(
            SecUser::query()->findOrFail($usuarioId),
            $tema ?? TemaPreferencia::from($actual['tema']),
            $idioma ?? $actual['idioma'],
            canales: $canales === null ? null : [...$actual['canales'], ...$canales],
        );

        return $this->de($usuarioId);
    }

    /** @return array{sonido: bool, vibracion: bool} */
    private function canalesDe(?SecUserPreferencia $preferencia): array
    {
        $canales = $preferencia->canales ?? [];

        return [
            'sonido' => (bool) ($canales['sonido'] ?? true),
            'vibracion' => (bool) ($canales['vibracion'] ?? true),
        ];
    }
}
