<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memento de navegación (17/9/2026, ampliado a PILA el mismo día): recuerda,
 * en sesión, la cadena de pantallas que el usuario fue dejando atrás al usar
 * accesos directos encadenados — cliente → "Nueva propiedad" → propiedad →
 * "Generar lotes" → lotes → "Siembra", o contrato → "Nueva orden de
 * aplicación" (cruza a `Operaciones`) — para que el botón "Volver"
 * (`x-molecules.boton-volver`) de CADA pantalla de la cadena vuelva un
 * escalón hacia atrás, no siempre al listado de su propio módulo.
 *
 * Un solo valor (la primera versión de este middleware) alcanza para UN
 * salto, pero se pisa a sí mismo apenas hay dos: cliente → propiedad ya
 * sobrescribía el origen "cliente" en cuanto propiedad abría OTRO acceso
 * directo hacia lotes. Una pila no tiene ese problema: cada acceso directo
 * apila un escalón nuevo: cada "Volver" saca el de arriba y cae en el
 * anterior — la cadena se puede recorrer completa, en cualquier profundidad.
 *
 * Cada escalón se identifica por su PROFUNDIDAD (`p`), no por su URL: así una ficha visitada dos veces
 * son dos pasos y «Volver» desanda exactamente el camino.
 *
 * Contrato:
 * - Un acceso directo lleva `?volver_a=&volver_texto=&volver_p=`: la pantalla que lo ofrece y la
 *   profundidad con la que se dibujó. Se recorta la pila a `volver_p` y se apila esa pantalla; F5 no
 *   duplica y, tras el Atrás del navegador, la pila vuelve sola a su punto. Sin `volver_p` válido
 *   (ausente, no numérico o mayor que la pila) se apila arriba, sin repetir el tope.
 * - «Volver» y el rastro llevan `?_volver=<p del escalón>`: quedan los anteriores a él y se redirige a la
 *   misma URL con `volver_p`, para que un F5 sepa dónde está.
 * - El resto de los requests del sub-flujo (POST del alta, redirect a `edit()`) no tocan la pila.
 * - La pantalla de entrada (el primer escalón) pedida sin marcas la vacía, igual que un listado
 *   (`*.index`) o «Inicio» sin query string.
 * - `volver_a` solo admite pantallas del propio panel y la pila guarda como mucho 20 escalones (cae el
 *   más viejo; las profundidades no se renumeran). La pila es una por sesión: dos pestañas la comparten.
 */
final class RecordarOrigenNavegacion
{
    private const CLAVE_SESION = 'navegacion_pila';

    private const MARCA_VOLVER = '_volver';

    private const TOPE = 20;

    /** Profundidad de la pila: la del escalón de arriba, o cero. */
    public static function profundidad(): int
    {
        $pila = self::pila(session(self::CLAVE_SESION, []));

        return $pila === [] ? 0 : $pila[count($pila) - 1]['p'];
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Solo una navegación (GET de una pantalla) mueve la pila.
        if (! $request->isMethod('GET') || $request->ajax()) {
            return $next($request);
        }

        $sesion = $request->session();
        $pila = self::pila($sesion->get(self::CLAVE_SESION, []));
        $marca = $request->query(self::MARCA_VOLVER);

        if ($marca !== null) {
            $hasta = self::numero($marca);
            $pila = $hasta === null || $hasta === 0 ? array_slice($pila, 0, -1) : self::recortar($pila, $hasta - 1);
            $sesion->put(self::CLAVE_SESION, $pila);

            return new RedirectResponse($request->fullUrlWithQuery([
                self::MARCA_VOLVER => null,
                'volver_a' => null,
                'volver_texto' => null,
                'volver_p' => $pila === [] ? 0 : $pila[count($pila) - 1]['p'],
            ]));
        }

        $url = $request->query('volver_a');
        $etiqueta = $request->query('volver_texto');
        $profundidad = self::numero($request->query('volver_p'));
        $tope = $pila === [] ? 0 : $pila[count($pila) - 1]['p'];

        if ($profundidad !== null && $profundidad > $tope) {
            $profundidad = null;
        }

        if (is_string($url) && is_string($etiqueta) && $etiqueta !== '' && self::esInterna($url, $request)) {
            if ($profundidad !== null) {
                $pila = self::recortar($pila, $profundidad);
            }

            $arriba = $pila === [] ? null : $pila[count($pila) - 1];

            if ($profundidad !== null || $arriba === null || self::huella($arriba['url']) !== self::huella($url)) {
                $pila[] = ['url' => $url, 'etiqueta' => mb_substr($etiqueta, 0, 80), 'p' => ($profundidad ?? $tope) + 1];
            }

            $sesion->put(self::CLAVE_SESION, array_slice($pila, -self::TOPE));
        } elseif ($profundidad !== null) {
            $sesion->put(self::CLAVE_SESION, self::recortar($pila, $profundidad));
        } elseif (($request->routeIs('*.index', 'panel.dashboard') && $request->query() === [])
            || ($pila !== [] && self::huella($pila[0]['url']) === self::huella($request->fullUrl()))) {
            // Entrada nueva por el menú, o el Atrás del navegador hasta la primera pantalla.
            $sesion->forget(self::CLAVE_SESION);
        }

        return $next($request);
    }

    /** @return list<array{url: string, etiqueta: string, p: int}> */
    private static function pila(mixed $guardada): array
    {
        $pila = [];

        foreach (is_array($guardada) ? array_values($guardada) : [] as $indice => $escalon) {
            $pila[] = ['url' => (string) $escalon['url'], 'etiqueta' => (string) $escalon['etiqueta'], 'p' => (int) ($escalon['p'] ?? $indice + 1)];
        }

        return $pila;
    }

    /**
     * @param  list<array{url: string, etiqueta: string, p: int}>  $pila
     * @return list<array{url: string, etiqueta: string, p: int}>
     */
    private static function recortar(array $pila, int $profundidad): array
    {
        return array_values(array_filter($pila, static fn (array $escalon): bool => $escalon['p'] <= $profundidad));
    }

    private static function numero(mixed $valor): ?int
    {
        return is_string($valor) && ctype_digit($valor) && strlen($valor) < 7 ? (int) $valor : null;
    }

    /** Solo pantallas del propio panel: nada de otros hosts, esquemas ni rutas fuera de `/panel`. */
    private static function esInterna(string $url, Request $request): bool
    {
        if ($url === '' || preg_match('/[\\\\\x00-\\x20]/', $url) === 1) {
            return false;
        }

        $partes = parse_url($url);

        if ($partes === false || isset($partes['user']) || isset($partes['pass'])) {
            return false;
        }

        if (isset($partes['scheme']) || isset($partes['host'])) {
            $origen = ($partes['scheme'] ?? '').'://'.($partes['host'] ?? '').(isset($partes['port']) ? ':'.$partes['port'] : '');

            if ($origen !== $request->getSchemeAndHttpHost()) {
                return false;
            }
        } elseif (! str_starts_with($url, '/')) {
            return false;
        }

        $ruta = $partes['path'] ?? '';
        $base = $request->getBaseUrl().'/panel';

        return ! str_contains(rawurldecode($ruta), '..') && ($ruta === $base || str_starts_with($ruta, $base.'/'));
    }

    /** La pantalla que nombra una URL, sin las marcas de navegación. */
    private static function huella(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        unset($query['volver_a'], $query['volver_texto'], $query['volver_p'], $query[self::MARCA_VOLVER]);
        ksort($query);

        return rtrim((string) parse_url($url, PHP_URL_PATH), '/').'?'.http_build_query($query);
    }
}
