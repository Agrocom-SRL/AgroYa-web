<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Controllers\Web;

use App\Dominios\Soporte\Aplicacion\AbrirTicketDesdeLaWeb;
use App\Dominios\Soporte\Aplicacion\ParametrosDeSoporte;
use App\Dominios\Soporte\Dominio\TipoDeMensajeWeb;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use App\Dominios\Soporte\Infraestructura\Http\Requests\CrearTicketWebRequest;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * `POST /soporte` (ADR 0112). Contra el abuso, sin servicios externos: campo trampa, tiempo mínimo de llenado y
 * límite por IP, por contacto y global; cada sello
 * de inicio sirve para un solo ticket. La respuesta depende solo de lo que la persona escribió: nunca dice si ese correo o
 * celular tiene cuenta.
 */
final class FormularioDeSoporteController
{
    /** Envíos por hora, por IP y por cada contacto. */
    public const ENVIOS_POR_HORA = 3;

    /** Una persona no llena el formulario en menos de esto. */
    public const SEGUNDOS_MINIMOS = 3;

    /** Lo que se recuerda de un sello usado; un sello más viejo que esto ya no se acepta. */
    private const VIGENCIA_DEL_SELLO = 86400;

    public function __construct(private readonly ParametrosDeSoporte $parametros) {}

    public function store(CrearTicketWebRequest $request, AbrirTicketDesdeLaWeb $abrir): RedirectResponse
    {
        $sello = (string) $request->input('inicio');
        // La clave sale del valor descifrado: el mismo sello cifrado de otra forma sigue siendo el mismo.
        $valor = $this->abrirSello($sello);
        $segundos = $valor === null ? 0 : now()->getTimestamp() - (int) Str::before($valor, '|');

        if ($segundos > self::VIGENCIA_DEL_SELLO) {
            return $this->rechazar('sello_vencido');
        }

        $clave = 'soporte-web|sello|'.sha1($valor ?? $sello);

        // Con candado: dos envíos a la vez del mismo formulario (doble clic) no crean dos tickets.
        return Cache::lock($clave.'|candado', 30)->block(10, function () use ($request, $abrir, $segundos, $clave): RedirectResponse {
            $huella = sha1(json_encode($request->only(['nombre', 'correo', 'celular', 'tipo', 'mensaje'])) ?: '');
            $usado = Cache::get($clave);

            if (is_array($usado)) {
                // Doble clic o recarga: la misma confirmación. Si cambió lo escrito, se pide enviar de nuevo con un sello nuevo.
                return $usado['huella'] === $huella ? $this->confirmar($usado['confirmacion']) : $this->rechazar('sello_usado');
            }

            if ($segundos < self::SEGUNDOS_MINIMOS) {
                return $this->rechazar('muy_rapido');
            }

            return $this->enviar($request, $abrir, $clave, $huella);
        });
    }

    private function enviar(CrearTicketWebRequest $request, AbrirTicketDesdeLaWeb $abrir, string $claveDelSello, string $huella): RedirectResponse
    {
        $correo = $request->filled('correo') ? mb_strtolower((string) $request->validated('correo')) : null;
        $celular = $request->celularNormalizado();
        $trampa = $request->filled('sitio_web');

        $claves = array_map(
            fn (string $valor): string => 'soporte-web|'.sha1($valor),
            array_values(array_filter(['ip:'.$request->ip(), $correo, $celular])),
        );

        foreach ($claves as $clave) {
            if (RateLimiter::tooManyAttempts($clave, self::ENVIOS_POR_HORA)) {
                return $this->rechazar('limite');
            }
        }

        $topes = [
            'hora' => ['soporte-web|global|hora', $this->parametros->webPorHora(), 3600],
            'dia' => ['soporte-web|global|dia', $this->parametros->webPorDia(), 86400],
        ];

        foreach ($topes as $ventana => [$clave, $maximo]) {
            if (! $trampa && RateLimiter::tooManyAttempts($clave, $maximo)) {
                Log::warning('Soporte web: se alcanzó el tope global de tickets.', ['ventana' => $ventana, 'maximo' => $maximo]);

                return $this->rechazar('tope_global')->with('ver_contacto', true);
            }
        }

        foreach ($claves as $clave) {
            RateLimiter::hit($clave, 3600);
        }

        // Campo trampa: la misma confirmación, sin ticket y sin gastar el tope global.
        if ($trampa) {
            $numero = (int) Ticket::withTrashed()->max('id') + 1;
        } else {
            foreach ($topes as [$clave, , $segundos]) {
                RateLimiter::hit($clave, $segundos);
            }

            $numero = $abrir->ejecutar(
                trim((string) $request->validated('nombre')),
                $correo,
                $celular,
                TipoDeMensajeWeb::from((string) $request->validated('tipo')),
                trim((string) $request->validated('mensaje')),
            )->id;
        }

        $confirmacion = [
            'numero' => $numero,
            // Sin el correo ni el celular: esto queda un día en la caché.
            'via' => $correo !== null ? 'correo' : 'celular',
        ];

        Cache::put($claveDelSello, ['huella' => $huella, 'confirmacion' => $confirmacion], self::VIGENCIA_DEL_SELLO);

        return $this->confirmar($confirmacion);
    }

    /** @param  array<string, mixed>  $confirmacion */
    private function confirmar(array $confirmacion): RedirectResponse
    {
        return redirect(route('sitio.soporte').'#escribir')->with('ticket_web', $confirmacion);
    }

    /** Vuelve al formulario con el motivo, sin perder lo escrito. */
    private function rechazar(string $motivo): RedirectResponse
    {
        return redirect(route('sitio.soporte').'#escribir')->withInput()->withErrors(['envio' => __('soporte.web.errores.'.$motivo)]);
    }

    private function abrirSello(string $sello): ?string
    {
        try {
            return Crypt::decryptString($sello);
        } catch (DecryptException) {
            return null;
        }
    }
}
