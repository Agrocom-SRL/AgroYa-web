<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Dominio\TemaPreferencia;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUserPreferencia;

/**
 * Tema e idioma de la app de la cuenta, guardados en el servidor (`sec_usuario_preferencias`, ADR 0099 §C) para que la cuenta
 * los encuentre en cualquier teléfono. El tema es `claro` u `oscuro`, igual que en el panel; sin nada guardado rige `claro` y
 * el idioma `es`. Cada cuenta lee y escribe solo lo suyo: el usuario sale del token, nunca del request.
 */
final class PreferenciasDeApp
{
    public function __construct(private readonly ActualizarPreferenciaUsuario $actualizar) {}

    /** @return array{tema: string, idioma: string} */
    public function de(int $usuarioId): array
    {
        $preferencia = SecUserPreferencia::query()->where('usuario_id', $usuarioId)->first();

        return [
            'tema' => ($preferencia->tema ?? TemaPreferencia::Claro)->value,
            'idioma' => (string) ($preferencia->idioma ?? 'es'),
        ];
    }

    /**
     * Guarda lo recibido; lo que no se envía conserva su valor.
     *
     * @return array{tema: string, idioma: string}
     */
    public function guardar(int $usuarioId, ?TemaPreferencia $tema, ?string $idioma): array
    {
        $actual = $this->de($usuarioId);

        $this->actualizar->ejecutar(
            SecUser::query()->findOrFail($usuarioId),
            $tema ?? TemaPreferencia::from($actual['tema']),
            $idioma ?? $actual['idioma'],
        );

        return $this->de($usuarioId);
    }
}
