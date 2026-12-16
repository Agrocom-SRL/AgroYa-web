<?php

namespace App\Dominios\Seguridad\Infraestructura\Whatsapp;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Compartido\Dominio\ValorDeConfiguracion;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\FalloDeEnvioDeCodigo;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Envía el código por la Cloud API de WhatsApp con una plantilla de categoría autenticación (ADR 0082): cuerpo con el
 * código y botón de URL con el mismo código, como exige Meta para «copiar código» y el autocompletado de Android.
 * El número, el token y la plantilla salen del panel con respaldo en `WHATSAPP_*`. Ni el código ni el token se
 * escriben en logs ni en mensajes de excepción.
 */
final class EnviadorWhatsappPlantilla implements EnviadorDeCodigo
{
    public function disponible(CanalDeCodigo $canal): bool
    {
        if ($canal !== CanalDeCodigo::Whatsapp) {
            return false;
        }

        return $this->enModoDeDesarrollo() || $this->configuracionCompleta();
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        if ($this->enModoDeDesarrollo()) {
            return;
        }

        $idNumero = $this->valor('integraciones.whatsapp_phone_number_id');
        $token = $this->valor('integraciones.whatsapp_token');
        $plantilla = $this->valor('integraciones.whatsapp_plantilla_nombre');

        if ($idNumero === '' || $token === '' || $plantilla === '') {
            throw new CanalNoDisponible(CanalDeCodigo::Whatsapp);
        }

        $idioma = $this->valor('integraciones.whatsapp_plantilla_idioma') ?: 'es';

        try {
            $respuesta = Http::withToken($token)
                ->timeout(8)
                ->acceptJson()
                ->post('https://graph.facebook.com/'.config('verificacion.whatsapp.graph_version', 'v21.0').'/'.$idNumero.'/messages', [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => ltrim($destino->valor, '+'),
                    'type' => 'template',
                    'template' => [
                        'name' => $plantilla,
                        'language' => ['code' => $idioma],
                        'components' => [
                            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $codigo]]],
                            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $codigo]]],
                        ],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new FalloDeEnvioDeCodigo(CanalDeCodigo::Whatsapp, 0, null);
        }

        if ($respuesta->failed()) {
            $codigoMeta = $respuesta->json('error.code');

            throw new FalloDeEnvioDeCodigo(CanalDeCodigo::Whatsapp, $respuesta->status(), is_numeric($codigoMeta) ? (int) $codigoMeta : null);
        }
    }

    private function configuracionCompleta(): bool
    {
        return $this->valor('integraciones.whatsapp_phone_number_id') !== ''
            && $this->valor('integraciones.whatsapp_token') !== ''
            && $this->valor('integraciones.whatsapp_plantilla_nombre') !== '';
    }

    /** Limpia al leer, porque hay instalaciones con el valor guardado con caracteres invisibles (U+2069 de Meta). */
    private function valor(string $clave): string
    {
        return ValorDeConfiguracion::limpiar((string) app(LecturaConfiguracion::class)->valor($clave));
    }

    private function enModoDeDesarrollo(): bool
    {
        return (bool) config('verificacion.modo_desarrollo') && in_array(config('app.env'), ['local', 'testing'], true);
    }
}
