<?php

namespace App\Dominios\Compartido\Dominio;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Cifras para leerlas en una frase («100 ha», «Bs 117», «Bs 9.187,50»), siempre sobre decimales exactos, nunca `float`. */
final class FormatoDeCifras
{
    /** Hectáreas sin ceros de relleno: «100», «12,5», «1.250,25». */
    public static function hectareasCortas(string $decimal): string
    {
        [$entera, $fraccion] = explode('.', (string) BigDecimal::of($decimal)->toScale(2, RoundingMode::HalfUp));
        $fraccion = rtrim($fraccion, '0');

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $entera).($fraccion === '' ? '' : ','.$fraccion);
    }

    /** Un precio por hectárea: «Bs 117» (entero) o «Bs 117,50». */
    public static function precio(string $decimal): string
    {
        $texto = MontoDelServicio::conFormato($decimal);

        return str_ends_with($texto, ',00') ? substr($texto, 0, -3) : $texto;
    }

    /** Un monto, igual que en el chat: «Bs 9.187,50». */
    public static function monto(string $decimal): string
    {
        return MontoDelServicio::conFormato($decimal);
    }
}
