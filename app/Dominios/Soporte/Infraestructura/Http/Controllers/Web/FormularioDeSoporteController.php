<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Controllers\Web;

use App\Dominios\Soporte\Aplicacion\AbrirTicketDesdeLaWeb;
use App\Dominios\Soporte\Dominio\TipoDeMensajeWeb;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use App\Dominios\Soporte\Infraestructura\Http\Requests\CrearTicketWebRequest;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

/**
 * `POST /soporte` (ADR 0112). Contra el abuso, sin servicios externos: campo trampa, tiempo mínimo de llenado y
 * límite por IP y por contacto. La respuesta depende solo de lo que la persona escribió: nunca dice si ese correo o
 * celular tiene cuenta.
 */
final class FormularioDeSoporteController
{
    /** Envíos por hora, por IP y por cada contacto. */
    public const ENVIOS_POR_HORA = 3;

    /** Una persona no llena el formulario en menos de esto. */
    public const SEGUNDOS_MINIMOS = 3;

    public function store(CrearTicketWebRequest $request, AbrirTicketDesdeLaWeb $abrir): RedirectResponse
    {
        $volver = route('sitio.soporte').'#escribir';

        if ($this->segundosDeLlenado((string) $request->input('inicio')) < self::SEGUNDOS_MINIMOS) {
            return redirect($volver)->withInput()->withErrors(['envio' => __('soporte.web.errores.muy_rapido')]);
        }

        $correo = $request->filled('correo') ? mb_strtolower((string) $request->validated('correo')) : null;
        $celular = $request->celularNormalizado();

        $claves = array_map(
            fn (string $valor): string => 'soporte-web|'.sha1($valor),
            array_values(array_filter(['ip:'.$request->ip(), $correo, $celular])),
        );

        foreach ($claves as $clave) {
            if (RateLimiter::tooManyAttempts($clave, self::ENVIOS_POR_HORA)) {
                return redirect($volver)->withInput()->withErrors(['envio' => __('soporte.web.errores.limite')]);
            }
        }

        foreach ($claves as $clave) {
            RateLimiter::hit($clave, 3600);
        }

        // Campo trampa: la misma confirmación, sin ticket.
        $numero = $request->filled('sitio_web')
            ? (int) Ticket::withTrashed()->max('id') + 1
            : $abrir->ejecutar(
                trim((string) $request->validated('nombre')),
                $correo,
                $celular,
                TipoDeMensajeWeb::from((string) $request->validated('tipo')),
                trim((string) $request->validated('mensaje')),
            )->id;

        return redirect($volver)->with('ticket_web', [
            'numero' => $numero,
            'via' => $correo !== null ? 'correo' : 'celular',
            'destino' => $correo ?? $celular,
        ]);
    }

    private function segundosDeLlenado(string $sello): int
    {
        try {
            return now()->getTimestamp() - (int) Crypt::decryptString($sello);
        } catch (DecryptException) {
            return 0;
        }
    }
}
