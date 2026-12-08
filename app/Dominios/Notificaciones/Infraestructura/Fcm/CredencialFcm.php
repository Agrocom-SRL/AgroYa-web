<?php

namespace App\Dominios\Notificaciones\Infraestructura\Fcm;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * La cuenta de servicio de Firebase, leída de `FIREBASE_CREDENTIALS` (ruta de archivo o JSON). Nunca se escribe en
 * logs, mensajes de error ni reportes: las excepciones no incluyen su contenido.
 */
final readonly class CredencialFcm
{
    private function __construct(
        public string $correo,
        public string $llavePrivada,
        public string $proyecto,
    ) {}

    /** `null` si no hay credencial configurada; lanza si la hay pero no sirve. */
    public static function desdeConfiguracion(?string $valor, ?string $proyecto = null): ?self
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        $json = str_starts_with($valor, '{') ? $valor : self::leerArchivo($valor);

        // Una ruta sin archivo (local, CI, servidor sin la clave puesta todavía) deja el push apagado, no la API.
        if ($json === '') {
            Log::warning('FIREBASE_CREDENTIALS apunta a un archivo que no existe: el push queda apagado.');

            return null;
        }

        $datos = json_decode($json, true);

        if (! is_array($datos) || ! is_string($datos['client_email'] ?? null) || ! is_string($datos['private_key'] ?? null)) {
            throw new InvalidArgumentException('FIREBASE_CREDENTIALS no es una cuenta de servicio de Firebase válida.');
        }

        $idProyecto = $proyecto !== null && $proyecto !== '' ? $proyecto : ($datos['project_id'] ?? null);

        if (! is_string($idProyecto) || $idProyecto === '') {
            throw new InvalidArgumentException('Falta el proyecto de Firebase (project_id en la credencial o FIREBASE_PROJECT_ID).');
        }

        return new self($datos['client_email'], $datos['private_key'], $idProyecto);
    }

    /** Ruta absoluta, o relativa a `base_path()` (por ejemplo `storage/app/firebase/credenciales.json`). */
    private static function leerArchivo(string $ruta): string
    {
        $absoluta = str_starts_with($ruta, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $ruta) === 1 ? $ruta : base_path($ruta);

        return is_file($absoluta) ? (string) file_get_contents($absoluta) : '';
    }
}
