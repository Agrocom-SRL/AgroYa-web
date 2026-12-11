<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\EsperaInvalida;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pone o quita de «en espera» la ficha de una cuenta de app (ADR 0066), con motivo obligatorio en los dos sentidos. Es la regla común de
 * cliente, operador y proveedor titular: cada módulo bloquea su propia ficha y la pasa acá. Escribe las tres columnas `en_espera_*`
 * (la bitácora las registra con quién y cuándo, porque las fichas son modelos con bitácora), avisa a la cuenta (bandeja y push) y anuncia el
 * cambio en vivo. No cambia el estado de aprobación ni toca nada más: la espera no es un bloqueo.
 */
final class CambiarEsperaDeCuenta
{
    /**
     * @param  Model  $ficha  la ficha ya bloqueada: `Cliente`, `Operador` o `Proveedor`.
     * @param  string  $sujetoTipo  `cliente`, `operador` o `proveedor`.
     *
     * @throws EsperaInvalida
     */
    public function ejecutar(Model $ficha, string $sujetoTipo, int $usuarioId, EstadoAprobacion $estado, bool $documentosCompletos, bool $poner, ?string $motivo, int $actorUsuarioId): void
    {
        $motivo = mb_substr(trim((string) $motivo), 0, 255);

        if ($motivo === '') {
            throw EsperaInvalida::motivoRequerido();
        }

        $enEspera = $ficha->getAttribute('en_espera_desde') !== null;

        if ($poner && $enEspera) {
            throw EsperaInvalida::yaEstaEnEspera();
        }

        if (! $poner && ! $enEspera) {
            throw EsperaInvalida::noEstaEnEspera();
        }

        if ($poner && $estado === EstadoAprobacion::Baja) {
            throw EsperaInvalida::cuentaDadaDeBaja();
        }

        $ahora = Carbon::now();

        $ficha->forceFill($poner
            ? ['en_espera_desde' => $ahora, 'en_espera_por' => $actorUsuarioId, 'en_espera_motivo' => $motivo]
            : ['en_espera_desde' => null, 'en_espera_por' => null, 'en_espera_motivo' => null])->save();

        $tipoDeAviso = $poner ? 'cuenta_en_espera' : 'cuenta_fuera_de_espera';
        $lado = $sujetoTipo === 'cliente' ? 'cliente' : 'proveedor';

        event(new AvisoDeSujeto(
            $tipoDeAviso,
            "{$tipoDeAviso}:{$sujetoTipo}-{$ficha->getKey()}:{$ahora->getTimestamp()}",
            ['motivo' => $motivo, 'alcance' => Texto::de("aprobacion.espera.alcance_{$lado}")],
            $sujetoTipo,
            (int) $ficha->getKey(),
            [$usuarioId],
        ));

        event(new EstadoDeCuentaCambio($usuarioId, $poner ? EstadoDeCuentaCambio::EN_ESPERA : EstadoDeCuentaCambio::FUERA_DE_ESPERA, $estado->value, $poner, $documentosCompletos));
    }
}
