<?php

namespace App\Dominios\Notificaciones\Infraestructura\Fcm;

use App\Dominios\Notificaciones\Contratos\EnviadorDePush;
use App\Dominios\Notificaciones\Dominio\MensajePush;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * FCM HTTP v1 directo, sin paquetes (ADR 0059): el token OAuth se obtiene firmando un JWT RS256 con la llave de la
 * cuenta de servicio (openssl) y se guarda en caché hasta poco antes de vencer. Un mensaje por token; ante 429/5xx/red
 * reintenta con espera corta. Un token `UNREGISTERED` se devuelve para que el llamador lo borre.
 *
 * Nada de lo que escribe a logs lleva tokens, texto del aviso ni la credencial.
 */
final class EnviadorDePushFcm implements EnviadorDePush
{
    private const string ALCANCE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const string URL_TOKEN = 'https://oauth2.googleapis.com/token';

    public function __construct(private readonly CredencialFcm $credencial) {}

    public function enviar(array $tokens, MensajePush $mensaje): array
    {
        $invalidos = [];

        foreach ($tokens as $token) {
            try {
                if ($this->enviarUno($token, $mensaje)) {
                    $invalidos[] = $token;
                }
            } catch (\Throwable $excepcion) {
                // Un aparato que falla no frena a los demás; el aviso sigue en la campana.
                Log::warning('Push no enviado a un aparato.', ['canal' => $mensaje->canal->value, 'motivo' => $excepcion::class]);
            }
        }

        return $invalidos;
    }

    /** @return bool `true` si el proveedor dio el token por inválido */
    private function enviarUno(string $token, MensajePush $mensaje): bool
    {
        $respuesta = $this->llamar($this->cliente(), $token, $mensaje);

        // El token OAuth pudo vencer o revocarse antes de lo esperado: se renueva una vez.
        if ($respuesta->status() === 401) {
            Cache::forget($this->claveDeCache());
            $respuesta = $this->llamar($this->cliente(), $token, $mensaje);
        }

        if ($respuesta->successful()) {
            return false;
        }

        $estado = (string) $respuesta->json('error.status', '');
        $codigoFcm = collect((array) $respuesta->json('error.details', []))->pluck('errorCode')->filter()->first();

        if ($codigoFcm === 'UNREGISTERED' || $estado === 'NOT_FOUND') {
            return true;
        }

        Log::warning('FCM rechazó un envío.', ['http' => $respuesta->status(), 'estado' => $estado, 'canal' => $mensaje->canal->value]);

        return false;
    }

    private function llamar(PendingRequest $cliente, string $token, MensajePush $mensaje): Response
    {
        return $cliente
            ->withToken($this->tokenDeAcceso())
            ->post("https://fcm.googleapis.com/v1/projects/{$this->credencial->proyecto}/messages:send", ['message' => $this->cuerpo($token, $mensaje)]);
    }

    private function cliente(): PendingRequest
    {
        return Http::timeout((int) config('fcm.timeout', 5))
            ->retry(
                (int) config('fcm.reintentos', 2) + 1,
                (int) config('fcm.espera_ms', 300),
                fn (\Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && in_array($e->response->status(), [429, 500, 502, 503, 504], true)),
                throw: false,
            );
    }

    /** @return array<string, mixed> */
    private function cuerpo(string $token, MensajePush $mensaje): array
    {
        $perfil = $mensaje->perfil;
        $notificacion = ['title' => $mensaje->titulo, 'body' => $mensaje->cuerpo];

        $android = [
            'priority' => 'HIGH',
            'ttl' => ((int) config('fcm.ttl', 86400)).'s',
            'notification' => array_filter([
                'channel_id' => $mensaje->categoria?->canalAndroid() ?? $perfil?->canalAndroid() ?? $mensaje->canal->value,
                // Sin el canal de sonido de la cuenta (ADR 0099 punto 5 bis), el push sale sin sonido propio. Android fija el
                // sonido y la vibración por canal al crearlo la primera vez (limitación del SO): si el canal local ya trae
                // sonido o vibración, este campo no lo cambia hasta que la app lo recree.
                'sound' => $mensaje->sonido ? $perfil?->sonido() : null,
                'notification_priority' => $mensaje->alarma ? 'PRIORITY_MAX' : null,
                // Apaga la vibración por defecto del canal para este mensaje; sigue sujeto a la limitación de arriba.
                'default_vibrate_timings' => $mensaje->vibracion ? null : false,
            ], static fn (mixed $valor): bool => $valor !== null),
        ];

        $aps = array_filter([
            'sound' => $mensaje->sonido ? ($perfil?->sonidoApns() ?? 'default') : null,
            'category' => $mensaje->categoria->value ?? $mensaje->canal->value,
        ], static fn (mixed $valor): bool => $valor !== null);

        if ($mensaje->alarma) {
            // Time-sensitive rompe el modo de concentración sin el permiso de alertas críticas de Apple (ADR 0068).
            $aps['interruption-level'] = 'time-sensitive';
        }

        $cuerpo = [
            'token' => $token,
            'data' => $mensaje->datos,
            'android' => $android,
            'apns' => [
                'headers' => ['apns-priority' => '10', 'apns-push-type' => 'alert'],
                'payload' => ['aps' => $aps],
            ],
        ];

        if ($mensaje->alarma && (bool) config('fcm.alarma_solo_datos', false)) {
            // Solo datos en Android: la app arma la notificación de pantalla completa en segundo plano. iOS sigue con su alerta.
            $cuerpo['data'] = [...$mensaje->datos, 'titulo' => $mensaje->titulo, 'cuerpo' => $mensaje->cuerpo];
            $cuerpo['apns']['payload']['aps']['alert'] = $notificacion;
            unset($cuerpo['android']['notification']);
        } else {
            $cuerpo['notification'] = $notificacion;
        }

        return $cuerpo;
    }

    private function tokenDeAcceso(): string
    {
        return Cache::remember($this->claveDeCache(), now()->addMinutes(50), function (): string {
            $respuesta = Http::asForm()->timeout((int) config('fcm.timeout', 5))->post(self::URL_TOKEN, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->firmarJwt(),
            ]);

            $token = $respuesta->successful() ? $respuesta->json('access_token') : null;

            if (! is_string($token) || $token === '') {
                throw new RuntimeException('Google no entregó el token de acceso para FCM (HTTP '.$respuesta->status().').');
            }

            return $token;
        });
    }

    private function claveDeCache(): string
    {
        return 'fcm.token_de_acceso.'.sha1($this->credencial->correo);
    }

    private function firmarJwt(): string
    {
        $ahora = time();
        $codificar = static fn (string $dato): string => rtrim(strtr(base64_encode($dato), '+/', '-_'), '=');

        $cabecera = $codificar((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $carga = $codificar((string) json_encode([
            'iss' => $this->credencial->correo,
            'scope' => self::ALCANCE,
            'aud' => self::URL_TOKEN,
            'iat' => $ahora,
            'exp' => $ahora + 3600,
        ]));

        if (! openssl_sign("{$cabecera}.{$carga}", $firma, $this->credencial->llavePrivada, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('No se pudo firmar la solicitud de token de FCM con la llave de la cuenta de servicio.');
        }

        return "{$cabecera}.{$carga}.".$codificar($firma);
    }
}
