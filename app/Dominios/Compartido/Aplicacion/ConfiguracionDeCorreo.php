<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;
use Throwable;

/**
 * El correo saliente efectivo del sistema: lo que el administrador cargó en
 * `/panel/configuracion` (pestaña Correo) manda; sin eso, el `.env` y
 * `config/mail.php` (Mailpit en desarrollo, `array` en pruebas) siguen igual.
 *
 * El correo sale siempre por una cuenta de Gmail o de Google Workspace, con conexión fija
 * (`configuracion.correo_gmail`): SMTP en `smtp.gmail.com`, puerto 465 y SSL (smtps).
 * "Cargado en la base" significa remitente y contraseña de
 * aplicación guardados; mientras falte alguno, {@see aplicar()} no toca nada: ni el mailer por defecto ni
 * el remitente. El correo del remitente es a la vez el usuario SMTP y la dirección From.
 *
 * La contraseña de aplicación solo pasa de la base (cifrada con `APP_KEY`) a `config()`
 * en memoria del proceso para armar el transporte: nunca se escribe en logs, respuestas
 * ni bitácora.
 */
final class ConfiguracionDeCorreo
{
    public function __construct(private readonly LecturaConfiguracion $lectura) {}

    /** ¿Hay remitente y contraseña de aplicación guardados en la base? */
    public function definidaEnBase(): bool
    {
        try {
            $filas = Configuracion::query()->whereIn('clave', ['correo.remitente', 'correo.password'])->get();
        } catch (Throwable) {
            // Antes de migrar no existe la tabla: el sistema sigue con el `.env`.
            return false;
        }

        return $filas->filter(fn (Configuracion $fila): bool => trim((string) $fila->valor) !== '')->count() === 2;
    }

    /** ¿Puede el sistema enviar correo de verdad (no solo al log)? */
    public function estaConfigurado(): bool
    {
        if ($this->definidaEnBase()) {
            return true;
        }

        $mailer = (string) config('mail.default');

        if ($mailer === 'log' || $mailer === '') {
            return false;
        }

        return $mailer !== 'smtp' || trim((string) config('mail.mailers.smtp.host')) !== '';
    }

    /** Vuelca la configuración de la base sobre `config('mail.*')` si existe; si no, no hace nada. */
    public function aplicar(): void
    {
        if (! $this->definidaEnBase()) {
            return;
        }

        // Google muestra la contraseña de aplicación en cuatro grupos separados por espacios.
        $contrasena = (string) preg_replace('/\s+/', '', (string) $this->lectura->valor('correo.password'));
        $remitente = trim((string) $this->lectura->valor('correo.remitente'));

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => (string) config('configuracion.correo_gmail.servidor'),
            'mail.mailers.smtp.port' => (int) config('configuracion.correo_gmail.puerto'),
            // `smtps`: TLS desde el inicio de la conexión (SSL en el 465).
            'mail.mailers.smtp.scheme' => 'smtps',
            'mail.mailers.smtp.auto_tls' => true,
            'mail.mailers.smtp.require_tls' => false,
            'mail.mailers.smtp.username' => $remitente,
            'mail.mailers.smtp.password' => $contrasena,
            'mail.mailers.smtp.timeout' => 15,
        ]);

        if (filter_var($remitente, FILTER_VALIDATE_EMAIL)) {
            config(['mail.from.address' => $remitente]);
        }

        config(['mail.from.name' => trim((string) $this->lectura->valor('correo.remitente_nombre')) ?: 'AgroYa']);
    }
}
