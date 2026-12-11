<?php

namespace App\Dominios\Seguridad\Infraestructura\Console;

use App\Dominios\Seguridad\Aplicacion\RecibirMensajeDeVerificacion;
use Illuminate\Console\Command;

/**
 * `php artisan seguridad:simular-whatsapp {telefono} {codigo}`: simula el mensaje entrante que Meta enviaría al webhook, para probar
 * la verificación sin Meta (ADR 0071). Solo con `APP_ENV` `local` o `testing`; no firma, no encola ni responde por WhatsApp.
 */
final class SimularMensajeDeWhatsappCommand extends Command
{
    protected $signature = 'seguridad:simular-whatsapp {telefono : Teléfono del remitente (+591...)} {codigo : Código de 6 dígitos que mostró la app}';

    protected $description = 'Simula el mensaje de WhatsApp de una persona para verificar su teléfono (solo local y testing)';

    public function handle(RecibirMensajeDeVerificacion $recibir): int
    {
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            $this->error('Solo disponible con APP_ENV local o testing.');

            return self::FAILURE;
        }

        $resultado = $recibir->ejecutar('simulado-'.uniqid('', true), (string) $this->argument('telefono'), (string) $this->argument('codigo'));

        $this->info('Resultado: '.$resultado->value);

        return $resultado->value === 'verificada' ? self::SUCCESS : self::FAILURE;
    }
}
