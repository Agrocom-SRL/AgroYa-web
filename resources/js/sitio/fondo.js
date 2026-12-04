/**
 * Fondo 3D del acceso al panel: la misma escena del inicio, con el mismo dron
 * y campo de Blender, en modo `relato`. Como en el acceso no hay scroll, el
 * carrusel de la galería (`resources/js/templates/auth-layout.js`) hace de
 * scroll: cada slide recorre un capítulo del relato mientras está activo, y al
 * volver del último al primero el relato empieza de nuevo, sin detenerse.
 *
 *   slide 1: portada → publicar la solicitud
 *   slide 2: solicitud → ofertas de operadores
 *   slide 3: ofertas → acuerdo con el operador elegido
 *   slide 4: acuerdo → trabajo terminado (el dron fumiga)
 *
 * Con «reducir movimiento», sin WebGL o en pantallas donde el panel visual está
 * oculto, la escena no se carga y quedan las fotos de la galería.
 */
import { iniciarEscenaDiferida } from './escena/arranque.js';

/** Último capítulo del relato (`fijarAvance` va de 0 a 4). */
const CAPITULO_FINAL = 4;
/** Respaldo si el carrusel no anuncia su intervalo. */
const DURACION_POR_DEFECTO_MS = 6000;

const suave = (x) => {
    const t = Math.min(1, Math.max(0, x));
    return t * t * (3 - 2 * t);
};

const contenedor = document.querySelector('[data-ag-escena]');
const galeria = contenedor?.closest('[data-ag-auth-gallery]') ?? null;
const slides = galeria ? [...galeria.querySelectorAll('[data-ag-auth-slide]')] : [];

let escena = null;
let cuadro = 0;
let slideActual = Math.max(0, slides.findIndex((slide) => slide.classList.contains('is-active')));
let inicioSlide = performance.now();
let duracionSlide = DURACION_POR_DEFECTO_MS;

/** Capítulo en el que empieza cada slide: se reparten los capítulos entre los slides. */
function capituloDelSlide(indice) {
    const total = Math.max(1, slides.length);
    return (indice * CAPITULO_FINAL) / total;
}

/**
 * Como al desplazarse por la portada: el slide se queda un momento en su
 * capítulo, avanza al siguiente y se detiene ahí para que la escena termine de
 * dibujarse antes de que cambie el texto.
 */
function avanceActual(ahora) {
    const desde = capituloDelSlide(slideActual);
    const hasta = slideActual === slides.length - 1 ? CAPITULO_FINAL : capituloDelSlide(slideActual + 1);
    const fraccion = (ahora - inicioSlide) / duracionSlide;
    return desde + (hasta - desde) * suave((fraccion - 0.15) / 0.55);
}

function animar(ahora) {
    escena?.fijarAvance(avanceActual(ahora));
    cuadro = requestAnimationFrame(animar);
}

function alCambiarSlide({ detail }) {
    const { indice, intervalo } = detail;
    // Del último al primero: el relato vuelve a la portada de un salto, no rebobinando
    // por los capítulos intermedios. Un salto a mano (indicadores) también es directo.
    const vuelveAlInicio = indice < slideActual;
    slideActual = indice;
    inicioSlide = performance.now();
    duracionSlide = intervalo || DURACION_POR_DEFECTO_MS;
    escena?.fijarAvance(capituloDelSlide(indice), { inmediato: vuelveAlInicio });
}

if (galeria) {
    galeria.addEventListener('ag:galeria-slide', alCambiarSlide);
}

iniciarEscenaDiferida(contenedor, {
    modo: galeria ? 'relato' : 'fondo',
    alListo: (creada) => {
        escena = creada;
        if (!galeria) {
            return;
        }
        // La escena llega con el carrusel ya andando: arranca en el capítulo del slide visible.
        escena.fijarAvance(avanceActual(performance.now()), { inmediato: true });
        cancelAnimationFrame(cuadro);
        cuadro = requestAnimationFrame(animar);
    },
});
