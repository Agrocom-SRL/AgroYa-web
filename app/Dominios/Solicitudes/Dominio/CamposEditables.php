<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Qué campos de una solicitud edita el cliente y cuándo (ADR 0065). Solo se edita antes de adjudicar: en `borrador`, `abierta`
 * y `con_ofertas`; desde `adjudicada` se rescinde y se vuelve a publicar (ADR 0064). Pura: sin Eloquent.
 *
 * Un cambio es **sustancial** si cambia el trabajo que los operadores ya cotizaron: qué terreno y cuántas hectáreas, qué
 * aplicación, sobre qué cultivo, cuántas veces y con qué tipo de insumo (líquido o sólido define el equipo). Sus ofertas
 * vigentes ya no hablan de lo mismo y se cierran. Todo lo demás (fecha, urgencia, observaciones, productos, quién aporta el
 * producto, limpieza, disposición de los lotes, precio y su justificación) es **menor**: las ofertas siguen y los ofertantes reciben un aviso.
 */
final class CamposEditables
{
    /** @var list<string> Cambiarlos cierra las ofertas vigentes. */
    public const array SUSTANCIALES = ['terreno_id', 'hectareas_solicitadas', 'tipo_aplicacion', 'cultivo', 'numero_aplicaciones', 'tipo_insumo'];

    /** @var list<string> Cambiarlos deja vivas las ofertas y avisa a quienes ofertaron. */
    public const array MENORES = ['productos', 'producto_indicado', 'aporta_producto', 'ventana_desde', 'ventana_hasta', 'urgente', 'fecha_limite', 'motivo_urgencia', 'limpieza', 'disposicion_lotes', 'detalle_hectareas', 'amplia_a_otros_departamentos', 'observaciones', 'precio_ha_propuesto', 'justificacion_precio'];

    /** @return list<string> */
    public static function todos(): array
    {
        return [...self::SUSTANCIALES, ...self::MENORES];
    }

    public static function admiteEdicion(EstadoSolicitud $estado): bool
    {
        return in_array($estado, [EstadoSolicitud::Borrador, EstadoSolicitud::Abierta, EstadoSolicitud::ConOfertas], true);
    }

    /** @return list<string> Vacía si el estado ya no admite edición. */
    public static function paraEstado(EstadoSolicitud $estado): array
    {
        return self::admiteEdicion($estado) ? self::todos() : [];
    }

    /** @param  list<string>  $camposCambiados */
    public static function esSustancial(array $camposCambiados): bool
    {
        return array_intersect($camposCambiados, self::SUSTANCIALES) !== [];
    }
}
