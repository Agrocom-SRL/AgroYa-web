<?php

namespace App\Dominios\Seguridad\Dominio;

use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Seguridad\Contratos\TipoCuenta;

/**
 * La pantalla de bloqueo de «Eliminar mi cuenta» es una lista de pendientes, cada uno con su acción (ADR 0099 §D): este
 * mapeo puro traduce el `motivo` que aporta cada {@see ParticipanteDeEliminacion} a la
 * acción que la app ofrece. Un mismo motivo puede tener una acción distinta según el tipo de cuenta: `servicio_en_curso`
 * del cliente se resuelve servicio por servicio; el de la cuenta de proveedor (operador) se resuelve de una sola vez con
 * «Dar de baja todos mis trabajos» (`POST /api/cuenta/trabajos-en-curso/baja`).
 */
final class AccionDeImpedimento
{
    public const string DAR_DE_BAJA_TRABAJOS = 'dar_de_baja_trabajos';

    public const string FINALIZAR_O_RESCINDIR_SERVICIO = 'finalizar_o_rescindir_servicio';

    public const string RETIRAR_RECLAMO = 'retirar_reclamo';

    public const string ESPERAR_RECLAMO = 'esperar_reclamo';

    public const string PEDIR_CAMBIO_DE_ENCARGADO = 'pedir_cambio_de_encargado';

    public static function de(string $motivo, TipoCuenta $tipoCuenta): string
    {
        return match ($motivo) {
            'servicio_en_curso' => $tipoCuenta === TipoCuenta::Proveedor ? self::DAR_DE_BAJA_TRABAJOS : self::FINALIZAR_O_RESCINDIR_SERVICIO,
            'reclamo_propio_abierto' => self::RETIRAR_RECLAMO,
            'reclamo_de_contraparte_abierto' => self::ESPERAR_RECLAMO,
            'operadores_vinculados' => self::PEDIR_CAMBIO_DE_ENCARGADO,
            default => $motivo,
        };
    }
}
