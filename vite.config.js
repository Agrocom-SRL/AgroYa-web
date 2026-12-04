import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            // `transicion-vista.css` va aparte del bundle a propósito:
            // `@view-transition` es una regla de documento y no se puede
            // acotar por selector, así que solo las pantallas del flujo de
            // autenticación la incluyen (ver ese archivo).
            input: [
                'resources/css/app.css',
                'resources/css/transicion-vista.css',
                'resources/js/app.js',
                // Sitio público: hoja y JS propios, sin el bundle del panel.
                'resources/css/sitio.css',
                'resources/js/sitio/comun.js',
                'resources/js/sitio/inicio.js',
                // Fondo 3D del acceso al panel (misma escena; el relato lo avanza el carrusel).
                'resources/css/escena.css',
                'resources/js/sitio/fondo.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
