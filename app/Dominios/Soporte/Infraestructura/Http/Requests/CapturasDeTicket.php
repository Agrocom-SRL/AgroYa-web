<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Requests;

use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** Reglas y lectura de las capturas (`capturas[]`, imágenes) de un ticket o de un mensaje: ADR 0050 y 0057. */
final class CapturasDeTicket
{
    /** @return array<string, mixed> */
    public static function reglas(): array
    {
        return [
            'capturas' => ['nullable', 'array', 'max:'.app(LimiteDeMedios::class)->porSubida()],
            'capturas.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.max(1, (int) config('medios.peso_maximo_kb', 300))],
        ];
    }

    /** @return list<UploadedFile> */
    public static function de(Request $request): array
    {
        $archivos = $request->file('capturas');

        if ($archivos instanceof UploadedFile) {
            return [$archivos];
        }

        return is_array($archivos) ? array_values($archivos) : [];
    }
}
