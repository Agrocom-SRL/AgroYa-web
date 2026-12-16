<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Contratos\VerificacionDeCelularIniciada;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\DemasiadosCodigos;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Inicia la verificación del celular por código de un solo uso (ADR 0086, sección 1): genera un código de 6 dígitos, guarda
 * solo su HMAC, lo envía por la plantilla de autenticación y devuelve el identificador y los plazos.
 *
 * - Vence a los 10 minutos; hay un solo código vigente por teléfono y app (pedir otro anula el anterior).
 * - Entre dos envíos al mismo teléfono y app pasan al menos 30 segundos (`DemasiadosCodigos` con `INTERVALO`).
 * - No consulta si el número tiene cuenta: la respuesta es la misma para cualquier número.
 * - El código en claro existe solo en memoria durante la llamada: no se persiste, no entra a la cola y no se escribe en
 *   logs ni en excepciones. Por eso el envío es en línea (un job necesitaría llevar el código en su carga).
 * - Con `VERIFICACION_MODO_DESARROLLO` (solo `local` y `testing`) no se envía nada y el código válido es `000000`.
 */
final class IniciarVerificacionDeCelular
{
    public const APPS = ['cliente', 'proveedor'];

    /** Segundos que se pide esperar si otra petición del mismo teléfono y app tiene el candado. */
    private const ESPERA_POR_CANDADO = 3;

    public function __construct(private readonly EnviadorDeCodigo $enviador) {}

    /**
     * @param  string  $app  `cliente` o `proveedor`.
     *
     * @throws InvalidArgumentException si el teléfono o la app no son válidos.
     * @throws CanalNoDisponible si el SMS no está disponible (sin proveedor, ADR 0086).
     * @throws DemasiadosCodigos si pasaron menos de 30 segundos desde el último envío (`segundos` = lo que falta).
     */
    public function ejecutar(string $telefono, string $app): VerificacionDeCelularIniciada
    {
        $e164 = NumeroDeTelefono::normalizar($telefono) ?? throw new InvalidArgumentException('Teléfono inválido.');

        if (! in_array($app, self::APPS, true)) {
            throw new InvalidArgumentException('App inválida.');
        }

        if (! $this->enviador->disponible(CanalDeCodigo::Sms)) {
            throw new CanalNoDisponible(CanalDeCodigo::Sms);
        }

        $desarrollo = $this->modoDeDesarrollo();
        $codigo = $desarrollo ? CodigosDeVerificacion::CODIGO_DE_DESARROLLO : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Un solo código vigente por teléfono y app aun con dos peticiones simultáneas: el candado serializa el caso de uso.
        // La clave lleva el teléfono y la app, nunca el código.
        $candado = Cache::lock('verificacion-celular:'.$app.'|'.$e164, 30);

        try {
            $candado->block(3);
        } catch (LockTimeoutException) {
            throw new DemasiadosCodigos(self::ESPERA_POR_CANDADO, DemasiadosCodigos::INTERVALO);
        }

        try {
            $registro = $this->crear($e164, $app, $codigo);

            if (! $desarrollo) {
                try {
                    $this->enviador->enviar(new DestinoDeCodigo(CanalDeCodigo::Sms, $e164, ''), $codigo, PropositoDeCodigo::VerificarTelefono);
                } catch (Throwable $falla) {
                    // Un envío que falló deja todo como estaba: los códigos previos siguen vigentes y el nuevo no existe.
                    try {
                        $registro->delete();
                    } catch (Throwable) {
                        // No enmascara la excepción original del envío.
                    }

                    throw $falla;
                }
            }

            // Recién con el envío hecho se anulan los previos.
            SecVerificacionDeTelefono::query()
                ->where('telefono', $e164)
                ->where('app', $app)
                ->whereNull('verificada_en')
                ->where('id', '!=', $registro->id)
                ->where('vence_en', '>', now())
                ->update(['vence_en' => now()]);
        } finally {
            $candado->release();
        }

        return new VerificacionDeCelularIniciada($registro->uuid, $registro->vence_en, $registro->reenviar_en);
    }

    private function crear(string $e164, string $app, string $codigo): SecVerificacionDeTelefono
    {
        return DB::transaction(function () use ($e164, $app, $codigo): SecVerificacionDeTelefono {
            $ultimo = SecVerificacionDeTelefono::query()
                ->where('telefono', $e164)
                ->where('app', $app)
                ->whereNull('verificada_en')
                ->lockForUpdate()
                ->max('reenviar_en');

            if ($ultimo !== null) {
                $faltan = (int) ceil(now()->diffInSeconds(Carbon::parse($ultimo), false));

                if ($faltan > 0) {
                    throw new DemasiadosCodigos($faltan, DemasiadosCodigos::INTERVALO);
                }
            }

            return SecVerificacionDeTelefono::query()->create([
                'uuid' => (string) Str::uuid(),
                'telefono' => $e164,
                'app' => $app,
                'codigo_hash' => CodigosDeVerificacion::hashDeCelular($app, $e164, $codigo),
                'intentos' => 0,
                'canal' => CanalDeCodigo::Sms->value,
                'enviada_en' => now(),
                'reenviar_en' => now()->addSeconds((int) config('verificacion.codigo.intervalo_reenvio_segundos', 30)),
                'vence_en' => now()->addMinutes((int) config('verificacion.celular.vigencia_minutos', 10)),
            ]);
        });
    }

    public function modoDeDesarrollo(): bool
    {
        return (bool) config('verificacion.modo_desarrollo') && in_array(config('app.env'), ['local', 'testing'], true);
    }
}
