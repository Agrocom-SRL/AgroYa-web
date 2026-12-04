/**
 * Arranque diferido de la escena 3D, compartido por el inicio del sitio y el
 * acceso al panel. Decide si vale la pena cargarla y, si sí, la importa
 * (three.js va en su propio fragmento) cuando la página ya se pintó.
 *
 * No se carga —y queda la imagen de respaldo— cuando:
 * - la persona pidió reducir el movimiento (`prefers-reduced-motion`);
 * - el navegador no tiene WebGL o lo dibuja por software;
 * - la conexión pide ahorrar datos o es 2G;
 * - el contenedor no se ve (p. ej. oculto por CSS en una pantalla chica);
 * - el equipo no llega a ~12 cuadros por segundo (la escena se retira sola).
 *
 * Si la persona activa «reducir movimiento» con la escena corriendo, se destruye.
 */

const consultaMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)');

/** WebGL con aceleración gráfica: un renderizador por software (SwiftShader, llvmpipe) no da la escena fluida. */
function hayWebGL() {
    try {
        const lienzo = document.createElement('canvas');
        const gl = window.WebGLRenderingContext && (lienzo.getContext('webgl2') || lienzo.getContext('webgl'));
        if (!gl) {
            return false;
        }
        const info = gl.getExtension('WEBGL_debug_renderer_info');
        const renderizador = info ? String(gl.getParameter(info.UNMASKED_RENDERER_WEBGL)) : '';
        gl.getExtension('WEBGL_lose_context')?.loseContext();
        return !/swiftshader|llvmpipe|software/i.test(renderizador);
    } catch {
        return false;
    }
}

function conexionLenta() {
    const conexion = navigator.connection;
    return Boolean(conexion && (conexion.saveData || /(^|-)2g$/.test(conexion.effectiveType || '')));
}

export function esMovil() {
    return window.matchMedia('(max-width: 767px), (pointer: coarse)').matches;
}

/** Terreno y soya de Blender: solo si la vista pasó las tres direcciones (los archivos existen). */
function urlsDelCampo({ dataset }) {
    const { agEscenaTerreno: terrenoUrl, agEscenaSoya: soyaUrl, agEscenaSoyaEstres: estresUrl } = dataset;
    return terrenoUrl && soyaUrl && estresUrl ? { terrenoUrl, soyaUrl, estresUrl } : null;
}

const INTERACCIONES = ['scroll', 'pointerdown', 'pointermove', 'touchstart', 'keydown', 'wheel'];

/**
 * En teléfonos la escena espera a la primera interacción (desplazar, tocar o
 * teclear): la portada se pinta y responde primero con la foto, y three.js
 * (~150 KB comprimido) solo se descarga si la persona se queda. En escritorio
 * arranca también sola, cuando el navegador queda libre tras la carga.
 */
function cuandoEsteLibre(tarea, { soloConInteraccion }) {
    let hecho = false;
    const una = () => {
        if (hecho) {
            return;
        }
        hecho = true;
        INTERACCIONES.forEach((evento) => window.removeEventListener(evento, una));
        'requestIdleCallback' in window ? requestIdleCallback(tarea, { timeout: 1500 }) : setTimeout(tarea, 200);
    };
    INTERACCIONES.forEach((evento) => window.addEventListener(evento, una, { once: true, passive: true }));

    if (soloConInteraccion) {
        return;
    }
    const alCargar = () => setTimeout(una, 1200);
    if (document.readyState === 'complete') {
        alCargar();
    } else {
        window.addEventListener('load', alCargar, { once: true });
    }
}

/**
 * @param {HTMLElement|null} contenedor elemento con `data-ag-escena`
 * @param {{ modo?: 'relato'|'fondo', alListo?: (escena: object) => void }} opciones
 */
export function iniciarEscenaDiferida(contenedor, { modo = 'relato', alListo } = {}) {
    if (!contenedor || consultaMovimiento.matches || conexionLenta() || contenedor.offsetParent === null || !hayWebGL()) {
        return;
    }

    const movil = esMovil();
    cuandoEsteLibre(async () => {
        if (consultaMovimiento.matches) {
            return;
        }
        try {
            const { crearEscena } = await import('./escena.js');
            const escena = await crearEscena(contenedor, {
                modo,
                movil,
                modeloUrl: contenedor.dataset.agEscenaModelo || null,
                campoUrls: urlsDelCampo(contenedor),
            });
            consultaMovimiento.addEventListener('change', (evento) => {
                if (evento.matches) {
                    escena.destruir();
                }
            });
            alListo?.(escena);
        } catch (error) {
            // Sin escena queda la imagen de respaldo; no es un error para la persona.
            console.warn('Escena 3D no disponible:', error);
        }
    }, { soloConInteraccion: movil });
}
