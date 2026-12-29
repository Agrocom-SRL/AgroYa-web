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
 * Contrato:
 * - Un link de acceso directo agrega `?volver_a=<url>&volver_texto=<etiqueta>`
 *   — la URL/etiqueta de la pantalla que lo ofrece, NUNCA la de destino. En
 *   cuanto este middleware ve los dos, apila esa pantalla (si no es ya la
 *   que está arriba de la pila — recargar la misma URL no duplica).
 * - El botón "Volver" arma su `href` con el tope de la pila + la marca
 *   `?_volver=1` — al aterrizar ahí, este middleware la ve, saca ESE escalón
 *   (ya lo usó) y redirige a la misma URL sin la marca (para que un F5
 *   posterior no vuelva a sacar otro escalón de encima).
 * - El resto de los requests del mismo sub-flujo (el POST del alta, el
 *   redirect a `edit()`) no traen ninguna de las dos marcas — la pila se
 *   queda como está, así sobrevive alta→edición sin que ningún controlador
 *   la vuelva a tocar.
 * - `volver_a` solo admite pantallas del propio panel, la pila guarda como mucho 20 escalones y
 *   llegar a una pantalla ya apilada (bucle, Atrás del navegador) la recorta hasta ella.
 *   La pila es una por sesión: dos pestañas la comparten.
 * - Visitar un listado (`*.index`) SIN query string reinicia la pila entera:
 *   es la señal de que el usuario entró por un módulo del sidebar a
 *   propósito (esas rutas nunca llevan query params — confirmado). Un
 *   listado CON query string (`panel.lotes.index?propiedad_id=`, el acceso
 *   "Ver lotes" del resumen de una propiedad con lotes ya cargados) es un
 *   escalón más de la cadena, no una entrada nueva — no la reinicia.
 */
final class RecordarOrigenNavegacion
{
    private const CLAVE_SESION = 'navegacion_pila';

    private const MARCA_VOLVER = '_volver';

    private const TOPE = 20;

    public function handle(Request $request, Closure $next): Response
    {
        // Solo una navegación (GET de una pantalla) mueve la pila.
        if (! $request->isMethod('GET') || $request->ajax()) {
            return $next($request);
        }

        $sesion = $request->session();
        $pila = $sesion->get(self::CLAVE_SESION, []);
        $destino = self::huella($request->fullUrl());
        $posicion = self::posicionDe($pila, $destino);

        if ($request->query(self::MARCA_VOLVER) !== null) {
            // Se corta en la pantalla a la que se vuelve; si no coincide (lleva `retorno`), sale el tope.
            $pila = array_slice($pila, 0, $posicion ?? max(count($pila) - 1, 0));
            $sesion->put(self::CLAVE_SESION, $pila);

            return new RedirectResponse(rtrim($request->fullUrlWithQuery([self::MARCA_VOLVER => null]), '?'));
        }

        $url = $request->query('volver_a');
        $etiqueta = $request->query('volver_texto');

        // Aterrizar en una pantalla ya apilada (bucle, o Atrás del navegador) recorta la pila hasta ella.
        if ($posicion !== null) {
            $pila = array_slice($pila, 0, $posicion);
            $sesion->put(self::CLAVE_SESION, $pila);
        }

        if (is_string($url) && is_string($etiqueta) && $etiqueta !== '' && self::esInterna($url, $request)) {
            $origen = self::huella($url);
            $previa = self::posicionDe($pila, $origen);
            $pila = $previa === null ? $pila : array_slice($pila, 0, $previa);

            if ($origen !== $destino) {
                $pila[] = ['url' => $url, 'etiqueta' => mb_substr($etiqueta, 0, 80)];
            }

            $sesion->put(self::CLAVE_SESION, array_slice($pila, -self::TOPE));
        } elseif ($request->routeIs('*.index') && $request->query() === []) {
            $sesion->forget(self::CLAVE_SESION);
        }

        return $next($request);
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
        unset($query['volver_a'], $query['volver_texto'], $query[self::MARCA_VOLVER]);
        ksort($query);

        return rtrim((string) parse_url($url, PHP_URL_PATH), '/').'?'.http_build_query($query);
    }

    /** @param list<array{url: string, etiqueta: string}> $pila */
    private static function posicionDe(array $pila, string $huella): ?int
    {
        foreach ($pila as $posicion => $escalon) {
            if (self::huella($escalon['url']) === $huella) {
                return $posicion;
            }
        }

        return null;
    }
}
