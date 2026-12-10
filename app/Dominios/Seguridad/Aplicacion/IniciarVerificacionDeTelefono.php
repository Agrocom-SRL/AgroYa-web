<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\VerificacionIniciada;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Empieza una verificación inversa por WhatsApp (ADR 0071): genera un código corto, lo guarda con hash y devuelve el
 * texto y el enlace `wa.me` con el mensaje ya escrito hacia el número de la empresa. No consulta si el teléfono ya tiene
 * cuenta: la respuesta es la misma para cualquier número, así no sirve para sondear cuentas (el `409 cuenta_ya_registrada`
 * aparece recién al registrar, con su propio tope). Pedir otra anula la anterior del mismo teléfono.
 */
final class IniciarVerificacionDeTelefono
{
    /**
     * @param  int|null  $usuarioId  La cuenta que verifica su teléfono; `null` en el registro, antes de que exista.
     *
     * @throws CanalNoDisponible si el número de la empresa no está configurado.
     * @throws InvalidArgumentException si el teléfono no es válido.
     */
    public function ejecutar(string $telefono, ?int $usuarioId = null): VerificacionIniciada
    {
        $e164 = NumeroDeTelefono::normalizar($telefono) ?? throw new InvalidArgumentException('Teléfono inválido.');
        $numero = $this->numeroDeLaEmpresa() ?? throw new CanalNoDisponible(CanalDeCodigo::Whatsapp);

        $vence = now()->addMinutes((int) config('verificacion.whatsapp.vigencia_minutos', 10));

        [$uuid, $codigo] = DB::transaction(function () use ($e164, $usuarioId, $vence): array {
            SecVerificacionDeTelefono::query()
                ->where('telefono', $e164)
                ->whereNull('verificada_en')
                ->where('vence_en', '>', now())
                ->update(['vence_en' => now()]);

            $codigo = $this->codigoLibre();
            $uuid = (string) Str::uuid();

            SecVerificacionDeTelefono::query()->create([
                'uuid' => $uuid,
                'usuario_id' => $usuarioId,
                'telefono' => $e164,
                'codigo_hash' => self::hash($codigo),
                'vence_en' => $vence,
            ]);

            return [$uuid, $codigo];
        });

        $texto = __('seguridad.verificacion_whatsapp.texto', ['codigo' => $codigo]);

        return new VerificacionIniciada(
            $uuid,
            $codigo,
            $texto,
            'https://wa.me/'.ltrim($numero, '+').'?text='.rawurlencode($texto),
            $numero,
            $vence,
        );
    }

    public static function hash(string $codigo): string
    {
        return hash_hmac('sha256', 'whatsapp-inverso|'.trim($codigo), (string) config('app.key'));
    }

    /** El número de la empresa en E.164, o `null` si no está configurado (o no es un teléfono). */
    public function numeroDeLaEmpresa(): ?string
    {
        $configurado = app(LecturaConfiguracion::class)->valor('integraciones.whatsapp_numero');

        return is_string($configurado) && trim($configurado) !== '' ? NumeroDeTelefono::normalizar($configurado) : null;
    }

    /** Seis dígitos que no estén vigentes en otra verificación: así el código basta para encontrar la verificación. */
    private function codigoLibre(): string
    {
        for ($intento = 0; $intento < 10; $intento++) {
            $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            $enUso = SecVerificacionDeTelefono::query()
                ->where('codigo_hash', self::hash($codigo))
                ->whereNull('verificada_en')
                ->where('vence_en', '>', now())
                ->exists();

            if (! $enUso) {
                return $codigo;
            }
        }

        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
