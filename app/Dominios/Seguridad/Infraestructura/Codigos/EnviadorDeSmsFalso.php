<?php

namespace App\Dominios\Seguridad\Infraestructura\Codigos;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use Illuminate\Support\Facades\Log;

/**
 * SMS de desarrollo (ADR 0086): mientras el dueño no elige el proveedor de SMS, en APP_ENV `local` o `testing` y con
 * `VERIFICACION_SMS_FALSO`, el código del celular se escribe en el log para probar en simuladores. En cualquier otro
 * entorno no está disponible, aunque la variable esté en verdadero: producción responde `503 canal_no_disponible`.
 *
 * Es el punto de extensión del canal: el proveedor real será otra implementación de {@see EnviadorDeCodigo} declarada
 * en `verificacion.canales.sms.adaptador`, y cuando exista este falso deja de usarse.
 */
final class EnviadorDeSmsFalso implements EnviadorDeCodigo
{
    public function disponible(CanalDeCodigo $canal): bool
    {
        return $canal === CanalDeCodigo::Sms && self::activo();
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        if (! $this->disponible($destino->canal)) {
            throw new CanalNoDisponible($destino->canal);
        }

        Log::info('SMS falso (solo desarrollo): código de verificación.', [
            'telefono' => $destino->valor,
            'codigo' => $codigo,
            'proposito' => $proposito->value,
        ]);
    }

    public static function activo(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('verificacion.sms_falso', false);
    }
}
