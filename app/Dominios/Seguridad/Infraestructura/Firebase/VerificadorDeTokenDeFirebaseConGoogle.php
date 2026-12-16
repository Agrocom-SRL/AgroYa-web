<?php

namespace App\Dominios\Seguridad\Infraestructura\Firebase;

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\VerificadorDeTokenDeFirebase;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\TokenDeFirebaseInvalido;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifica un ID token de Firebase Auth como pide Google (ADR 0087, enmienda del paso 3), sin el SDK de Admin ni una
 * credencial de servicio:
 *
 * - Firma RS256 con una de las claves públicas de `securetoken@system.gserviceaccount.com`, elegida por el `kid` de la
 *   cabecera. Las claves se cachean el tiempo que dice su `Cache-Control: max-age`.
 * - `aud` = id del proyecto, `iss` = `https://securetoken.google.com/<proyecto>`, `exp` futuro, `iat` y `auth_time`
 *   pasados, `auth_time` no más viejo que `verificacion.firebase.antiguedad_maxima_minutos`, `sub` no vacío,
 *   `firebase.sign_in_provider` = `phone` y `phone_number` presente.
 *
 * El token nunca se escribe en logs ni en excepciones.
 */
final class VerificadorDeTokenDeFirebaseConGoogle implements VerificadorDeTokenDeFirebase
{
    public const URL_CLAVES = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    public const CLAVE_DE_CACHE = 'firebase:claves-publicas';

    /** Tolerancia de reloj entre Google y este servidor, en segundos. */
    private const TOLERANCIA = 60;

    public function telefonoVerificado(string $idToken): string
    {
        $proyecto = (string) config('verificacion.firebase.proyecto');

        if ($proyecto === '') {
            throw new CanalNoDisponible(CanalDeCodigo::Sms);
        }

        $claves = array_map(fn (string $pem): Key => new Key($pem, 'RS256'), $this->claves());

        [$antesLeeway, $antesAhora] = [JWT::$leeway, JWT::$timestamp];
        JWT::$leeway = self::TOLERANCIA;
        JWT::$timestamp = now()->getTimestamp();

        try {
            $datos = (array) JWT::decode(trim($idToken), $claves);
        } catch (Throwable $falla) {
            throw new TokenDeFirebaseInvalido('firma: '.$falla::class);
        } finally {
            [JWT::$leeway, JWT::$timestamp] = [$antesLeeway, $antesAhora];
        }

        return self::telefonoDeLosDatos($datos, $proyecto);
    }

    /**
     * Las comprobaciones de contenido, aparte de la firma (las usa también la prueba).
     *
     * @param  array<string, mixed>  $datos
     */
    public static function telefonoDeLosDatos(array $datos, string $proyecto): string
    {
        $ahora = now()->getTimestamp();
        $firebase = (array) ($datos['firebase'] ?? []);
        $authTime = $datos['auth_time'] ?? null;
        $maxima = (int) config('verificacion.firebase.antiguedad_maxima_minutos', 10) * 60;

        $motivo = match (true) {
            ($datos['aud'] ?? null) !== $proyecto => 'aud',
            ($datos['iss'] ?? null) !== 'https://securetoken.google.com/'.$proyecto => 'iss',
            ! is_numeric($datos['exp'] ?? null) || (int) $datos['exp'] <= $ahora - self::TOLERANCIA => 'exp',
            ! is_numeric($datos['iat'] ?? null) || (int) $datos['iat'] > $ahora + self::TOLERANCIA => 'iat',
            ! is_numeric($authTime) || (int) $authTime > $ahora + self::TOLERANCIA => 'auth_time',
            (int) $authTime < $ahora - $maxima => 'auth_time_viejo',
            ! is_string($datos['sub'] ?? null) || $datos['sub'] === '' => 'sub',
            ($firebase['sign_in_provider'] ?? null) !== 'phone' => 'proveedor',
            ! is_string($datos['phone_number'] ?? null) || $datos['phone_number'] === '' => 'telefono',
            default => null,
        };

        if ($motivo !== null) {
            throw new TokenDeFirebaseInvalido($motivo);
        }

        return (string) $datos['phone_number'];
    }

    /** @return array<string, string> certificados PEM por `kid`. */
    private function claves(): array
    {
        $guardadas = Cache::get(self::CLAVE_DE_CACHE);

        if (is_array($guardadas) && $guardadas !== []) {
            /** @var array<string, string> $guardadas */
            return $guardadas;
        }

        $respuesta = null;
        $claves = null;

        try {
            $respuesta = Http::timeout(5)->acceptJson()->get(self::URL_CLAVES);
            $claves = $respuesta->successful() ? $respuesta->json() : null;
        } catch (Throwable $falla) {
            Log::warning('No se pudieron leer las claves públicas de Firebase.', ['error' => $falla::class]);
        }

        if ($respuesta === null || ! is_array($claves) || $claves === [] || array_filter($claves, 'is_string') !== $claves) {
            // Sin claves no se puede verificar nada: el canal SMS no está disponible ahora (503), no es culpa del token.
            throw new CanalNoDisponible(CanalDeCodigo::Sms);
        }

        $segundos = 3600;
        if (preg_match('/max-age=(\d+)/', $respuesta->header('Cache-Control'), $m) === 1) {
            $segundos = max(60, (int) $m[1]);
        }

        Cache::put(self::CLAVE_DE_CACHE, $claves, $segundos);

        /** @var array<string, string> $claves */
        return $claves;
    }
}
