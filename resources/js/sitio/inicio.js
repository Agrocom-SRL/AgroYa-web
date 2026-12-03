/**
 * Inicio del sitio público (`/`): arranca la escena 3D del relato y le pasa
 * el avance del scroll, marca el capítulo activo y revela las secciones al
 * entrar en pantalla (solo sin «reducir movimiento»).
 */
import { iniciarEscenaDiferida } from './escena/arranque.js';

const relato = document.querySelector('[data-ag-relato]');
const capitulos = relato ? [...relato.querySelectorAll('[data-ag-capitulo]')] : [];

/** Avance de 0 (portada) a 4 (último capítulo), según la mitad de la pantalla. */
function avanceDelRelato() {
    const medio = window.innerHeight * 0.55;
    const centros = capitulos.map((capitulo) => {
        const caja = capitulo.getBoundingClientRect();
        return caja.top + caja.height / 2;
    });
    if (centros.length === 0 || medio <= centros[0]) {
        return 0;
    }
    for (let i = 0; i < centros.length - 1; i++) {
        if (medio <= centros[i + 1]) {
            return i + (medio - centros[i]) / (centros[i + 1] - centros[i]);
        }
    }
    return centros.length - 1;
}

let escena = null;
let pendiente = false;

function actualizar() {
    pendiente = false;
    const avance = avanceDelRelato();
    const activo = Math.round(avance);
    capitulos.forEach((capitulo, i) => capitulo.classList.toggle('is-activo', i === activo));
    escena?.fijarAvance(avance);
}

function programar() {
    if (!pendiente) {
        pendiente = true;
        requestAnimationFrame(actualizar);
    }
}

if (relato) {
    window.addEventListener('scroll', programar, { passive: true });
    window.addEventListener('resize', programar, { passive: true });
    actualizar();

    iniciarEscenaDiferida(relato.querySelector('[data-ag-escena]'), {
        modo: 'relato',
        alListo: (creada) => {
            escena = creada;
            actualizar();
        },
    });
}

// Revelado de secciones: el CSS solo oculta con la clase `js` y sin «reducir movimiento».
const revelables = document.querySelectorAll('[data-ag-revelar]');
if ('IntersectionObserver' in window && revelables.length > 0) {
    const observador = new IntersectionObserver(
        (entradas) => {
            for (const entrada of entradas) {
                if (entrada.isIntersecting) {
                    entrada.target.classList.add('is-visible');
                    observador.unobserve(entrada.target);
                }
            }
        },
        { rootMargin: '0px 0px -10% 0px' },
    );
    revelables.forEach((elemento) => observador.observe(elemento));
} else {
    revelables.forEach((elemento) => elemento.classList.add('is-visible'));
}
