<?php

namespace App\Dominios\Notificaciones\Infraestructura;

use App\Dominios\Compartido\Dominio\FormatoDeCifras;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use Illuminate\Support\Facades\Lang;

/**
 * El texto de un aviso a partir de su tipo y sus parámetros. Un aviso entregado antes de que el texto
 * nombrara la solicitud (sin `referencia`) conserva su redacción de entonces (`notificaciones.anterior.*`).
 */
final class TextoDeAviso
{
    /** @param array<string, mixed>|null $parametros */
    public static function de(TipoNotificacion $tipo, ?array $parametros): string
    {
        $parametros = self::conCifrasLegibles($parametros ?? []);

        if (! array_key_exists('referencia', $parametros) && array_key_exists($tipo->value, (array) Lang::get('notificaciones.anterior'))) {
            return __("notificaciones.anterior.{$tipo->value}", $parametros);
        }

        if ($tipo === TipoNotificacion::SolicitudFinalizada && in_array($parametros['finalizada_por'] ?? null, ['cliente', 'proveedor', 'administrador'], true)) {
            return __("notificaciones.finalizada_por.{$parametros['finalizada_por']}", $parametros);
        }

        return __($tipo->claveDeTitulo(), $parametros);
    }

    /**
     * Los datos exactos del aviso para las apps (`datos` en `GET /api/notificaciones`): solo lo que la cuenta ya
     * vio en el texto. `null` cuando el aviso no los trae (los avisos viejos y los que no hablan de una oferta).
     *
     * @param  array<string, mixed>|null  $parametros
     * @return array<string, string>|null
     */
    public static function datos(?array $parametros): ?array
    {
        $claves = ['dato_precio_por_hectarea' => 'precio_por_hectarea', 'dato_proveedor' => 'proveedor', 'dato_hectareas' => 'hectareas', 'dato_cultivo' => 'cultivo', 'dato_reclamo_id' => 'reclamo_id', 'dato_solicitud_republicada_en' => 'solicitud_republicada_en'];
        $datos = [];

        foreach ($claves as $guardada => $publica) {
            if (isset($parametros[$guardada])) {
                $datos[$publica] = (string) $parametros[$guardada];
            }
        }

        return $datos === [] ? null : $datos;
    }

    /**
     * Un precio o monto guardado crudo («100.0000», de avisos anteriores al formato o de reglas que no lo
     * formatean) se escribe para una persona («Bs 100»). Lo que ya viene formateado no se toca.
     *
     * @param  array<string, mixed>  $parametros
     * @return array<string, mixed>
     */
    private static function conCifrasLegibles(array $parametros): array
    {
        foreach (['precio' => 'precio', 'monto' => 'monto'] as $clave => $formato) {
            if (isset($parametros[$clave]) && preg_match('/^-?\d+(\.\d+)?$/', (string) $parametros[$clave]) === 1) {
                $parametros[$clave] = FormatoDeCifras::$formato((string) $parametros[$clave]);
            }
        }

        // Las hectáreas crudas llevan siempre cuatro decimales («12.0000»); «1.250» ya formateado no cuenta.
        if (isset($parametros['hectareas']) && preg_match('/^-?\d+\.\d{4}$/', (string) $parametros['hectareas']) === 1) {
            $parametros['hectareas'] = FormatoDeCifras::hectareasCortas((string) $parametros['hectareas']);
        }

        return $parametros;
    }
}
