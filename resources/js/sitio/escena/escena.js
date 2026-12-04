/**
 * Escena 3D del sitio: un dron agrícola sobrevuela un campo en hileras al
 * amanecer, con niebla y rocío de aspersión.
 *
 * Dos modos:
 * - `relato` (inicio): la cámara recorre el proceso según el avance del scroll
 *   (`fijarAvance(0..4)`): 0 portada, 1 publicar la solicitud (se dibuja el
 *   lote), 2 ofertas de operadores (aparecen tres marcadores), 3 acuerdo (uno
 *   queda elegido y se une al lote), 4 trabajo terminado (el dron fumiga y las
 *   hileras tratadas cambian de tono).
 *   En el acceso al panel el mismo relato lo avanza el carrusel de la galería
 *   (`resources/js/sitio/fondo.js`) en lugar del scroll.
 * - `fondo`: la cámara orbita despacio alrededor del dron, sin relato.
 *
 * Se carga solo después del primer render y solo si hay WebGL y no se pidió
 * reducir el movimiento (`arranque.js`). Los colores salen de los tokens CSS
 * (`tokens/primitives/escena.css` y `brand.css`), nunca de un hex en este archivo.
 */
import * as THREE from 'three';
import { cargarDronGlb, crearDronProcedimental } from './dron.js';
import { cargarRecursosDelCampo, crearCampo } from './campo.js';

const LOTE = { ancho: 44, fondo: 30 };

const MARCADORES = [
    new THREE.Vector3(-31, 0, 9),
    new THREE.Vector3(29, 0, -12),
    new THREE.Vector3(5, 0, 25),
];
const ELEGIDO = 1;

/**
 * Cámara por capítulo del relato. `seguir` = 1: posición y mira relativas al
 * dron; 0: absolutas en el mundo.
 */
const TOMAS = [
    { pos: [-8.5, 1.6, 8.5], mira: [-2.6, 0.9, 0], seguir: 1 },
    { pos: [0, 50, 36], mira: [0, 0, 1], seguir: 0 },
    { pos: [-24, 58, 66], mira: [0, 0, 2], seguir: 0 },
    // `entre`: encuadra el marcador elegido y el dron juntos (el enlace del acuerdo los une).
    { pos: [44, 15, 18], mira: [14, 1, -6], seguir: 0, entre: 1 },
    { pos: [7.5, 4.2, 8.5], mira: [0, -0.8, 0], seguir: 1 },
];

const suave = (a, b, x) => {
    const t = Math.min(1, Math.max(0, (x - a) / (b - a)));
    return t * t * (3 - 2 * t);
};

function leerColores() {
    const estilos = getComputedStyle(document.documentElement);
    const color = (nombre) => {
        const valor = estilos.getPropertyValue(nombre).trim();
        // Sin el token (hoja de estilos aún no cargada): gris neutro, no un color de marca.
        return valor ? new THREE.Color(valor) : new THREE.Color().setScalar(0.5);
    };

    return {
        cieloAlto: color('--ag-escena-cielo-alto'),
        cieloMedio: color('--ag-escena-cielo-medio'),
        horizonte: color('--ag-escena-horizonte'),
        sol: color('--ag-escena-sol'),
        luzCielo: color('--ag-escena-luz-cielo'),
        luzSuelo: color('--ag-escena-luz-suelo'),
        suelo: color('--ag-escena-suelo'),
        surco: color('--ag-escena-surco'),
        cultivo: color('--ag-escena-cultivo'),
        cultivoClaro: color('--ag-escena-cultivo-claro'),
        tratado: color('--ag-escena-tratado'),
        sueloSeco: color('--ag-escena-suelo-seco'),
        cultivoEstres: color('--ag-escena-cultivo-estres'),
        cultivoProtegido: color('--ag-escena-cultivo-protegido'),
        arbol: color('--ag-escena-arbol'),
        rocio: color('--ag-escena-rocio'),
        dronCuerpo: color('--ag-escena-dron-cuerpo'),
        dronBrazo: color('--ag-escena-dron-brazo'),
        tanque: color('--ag-escena-tanque'),
        ambar: color('--ag-brand-light-amber'),
        verde: color('--ag-brand-dark-primary'),
    };
}

function texturaSuelo(colores, movil) {
    const lienzo = document.createElement('canvas');
    lienzo.width = 128;
    lienzo.height = 128;
    const ctx = lienzo.getContext('2d');
    const imgData = ctx.createImageData(128, 128);
    const data = imgData.data;

    // Generar textura con ruido procedural usando píxeles directamente
    const baseColor = colores.suelo;
    const surcoColor = colores.surco;

    // Relleno base y ruido
    for (let y = 0; y < 128; y++) {
        for (let x = 0; x < 128; x++) {
            const idx = (y * 128 + x) * 4;

            // Color base
            const isSurco = y % 20 < 2;
            const color = isSurco ? surcoColor : baseColor;
            const oscuridad = isSurco ? 0.8 : (0.75 + Math.random() * 0.2);

            data[idx] = Math.round(color.r * 255 * oscuridad);     // R
            data[idx + 1] = Math.round(color.g * 255 * oscuridad); // G
            data[idx + 2] = Math.round(color.b * 255 * oscuridad); // B
            data[idx + 3] = 255;                                     // A
        }
    }

    ctx.putImageData(imgData, 0, 0);

    const textura = new THREE.CanvasTexture(lienzo);
    textura.colorSpace = THREE.SRGBColorSpace;
    textura.wrapS = THREE.RepeatWrapping;
    textura.wrapT = THREE.RepeatWrapping;
    textura.repeat.set(140, 140);
    textura.anisotropy = movil ? 1 : 4;
    return textura;
}

function texturaGota() {
    const estilos = getComputedStyle(document.documentElement);
    const lienzo = document.createElement('canvas');
    lienzo.width = 32;
    lienzo.height = 32;
    const ctx = lienzo.getContext('2d');
    const degradado = ctx.createRadialGradient(16, 16, 0, 16, 16, 16);
    degradado.addColorStop(0, estilos.getPropertyValue('--ag-escena-particula').trim());
    degradado.addColorStop(0.4, estilos.getPropertyValue('--ag-escena-particula-media').trim());
    degradado.addColorStop(1, estilos.getPropertyValue('--ag-escena-particula-nula').trim());
    ctx.fillStyle = degradado;
    ctx.fillRect(0, 0, 32, 32);
    const textura = new THREE.CanvasTexture(lienzo);
    textura.colorSpace = THREE.SRGBColorSpace;
    return textura;
}

function crearCielo(colores, direccionSol) {
    const material = new THREE.ShaderMaterial({
        side: THREE.BackSide,
        depthWrite: false,
        fog: false,
        uniforms: {
            alto: { value: colores.cieloAlto },
            medio: { value: colores.cieloMedio },
            horizonte: { value: colores.horizonte },
            sol: { value: colores.sol },
            direccionSol: { value: direccionSol },
        },
        vertexShader: /* glsl */ `
            varying vec3 vDireccion;
            void main() {
                vDireccion = normalize(position);
                gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
            }
        `,
        fragmentShader: /* glsl */ `
            uniform vec3 alto;
            uniform vec3 medio;
            uniform vec3 horizonte;
            uniform vec3 sol;
            uniform vec3 direccionSol;
            varying vec3 vDireccion;
            void main() {
                float h = clamp(vDireccion.y, 0.0, 1.0);
                vec3 color = mix(horizonte, medio, smoothstep(0.0, 0.18, h));
                color = mix(color, alto, smoothstep(0.18, 0.7, h));
                float brillo = max(dot(normalize(vDireccion), normalize(direccionSol)), 0.0);
                color += sol * (pow(brillo, 24.0) * 0.9 + pow(brillo, 4.0) * 0.18);
                gl_FragColor = vec4(color, 1.0);
                #include <colorspace_fragment>
            }
        `,
    });
    return new THREE.Mesh(new THREE.SphereGeometry(420, 32, 16), material);
}

/** Fuerte al salir de reposo y suave al llegar (ease-out de 4.º grado). */
const salidaSuave = (x) => 1 - (1 - x) ** 4;

/**
 * Transición por tiempo hacia 0 o 1: el avance es lineal y lo que se ve lleva
 * ease-out, así que dura lo mismo siempre y, si el objetivo cambia a mitad,
 * vuelve desde donde va (sin saltos).
 *
 * @param {number} segundosEntrando lo que tarda en ir de 0 a 1
 */
function crearTransicion(segundosEntrando) {
    let avance = 0;
    let objetivo = 0;
    let espera = 0;
    return {
        /** Fija el objetivo; el retardo (s) solo se aplica al cambiar de objetivo. */
        ir(nuevo, retardo) {
            if (nuevo !== objetivo) {
                objetivo = nuevo;
                espera = retardo;
            }
        },
        /** @returns {number} valor suavizado de 0 a 1 */
        avanzar(dt, segundosSaliendo) {
            if (espera > 0) {
                espera -= dt;
            } else if (avance !== objetivo) {
                const paso = dt / (objetivo > avance ? segundosEntrando : segundosSaliendo);
                avance = objetivo > avance ? Math.min(objetivo, avance + paso) : Math.max(objetivo, avance - paso);
            }
            return salidaSuave(avance);
        },
    };
}

/**
 * @param {HTMLElement} contenedor
 * @param {{ modo?: 'relato'|'fondo', movil?: boolean, modeloUrl?: string, campoUrls?: { terrenoUrl: string, soyaUrl: string, estresUrl: string } }} opciones
 *        `campoUrls`: terreno y soya de Blender; sin ellos (o si no cargan) el campo es procedimental.
 */
export async function crearEscena(contenedor, { modo = 'relato', movil = false, modeloUrl = null, campoUrls = null } = {}) {
    const colores = leerColores();
    const sombras = !movil;

    const renderer = new THREE.WebGLRenderer({ antialias: !movil, powerPreference: movil ? 'low-power' : 'high-performance', alpha: false });
    const razonDePixeles = Math.min(window.devicePixelRatio || 1, movil ? 1.25 : 1.75);
    renderer.setPixelRatio(razonDePixeles);
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    // Neutral (Khronos): comprime las luces altas sin desteñir los verdes ni el ámbar, a diferencia de ACES.
    renderer.toneMapping = THREE.NeutralToneMapping;
    renderer.toneMappingExposure = 1.0;
    renderer.shadowMap.enabled = sombras;
    renderer.shadowMap.type = THREE.PCFShadowMap;
    renderer.domElement.className = 'ag-escena__lienzo';
    renderer.domElement.setAttribute('aria-hidden', 'true');

    const escena = new THREE.Scene();
    // Niebla más suave y atmosférica: comienza más lejos pero es más densa en el horizonte
    const colorNiebla = colores.horizonte.clone().lerp(colores.cieloMedio, 0.4);
    escena.fog = new THREE.Fog(colorNiebla, 50, 250);

    const camara = new THREE.PerspectiveCamera(45, 1, 0.1, 900);

    // Luz de amanecer: sol bajo detrás del dron para que el rocío brille a contraluz.
    const direccionSol = new THREE.Vector3(70, 16, -80).normalize();
    escena.add(new THREE.HemisphereLight(colores.luzCielo, colores.luzSuelo, 1.3));

    // Luz solar: más cálida en amanecer, con sombras suaves
    const sol = new THREE.DirectionalLight(colores.sol, 2.6);
    sol.position.copy(direccionSol).multiplyScalar(70);
    sol.castShadow = sombras;
    if (sombras) {
        sol.shadow.mapSize.set(2048, 2048);  // Mejor resolución para sombras más suaves
        sol.shadow.camera.left = -10;
        sol.shadow.camera.right = 10;
        sol.shadow.camera.top = 10;
        sol.shadow.camera.bottom = -10;
        sol.shadow.camera.far = 160;
        sol.shadow.bias = -0.0012;  // Más suave
        sol.shadow.radius = 1.2;  // Sombras más suaves
    }
    escena.add(sol, sol.target);

    escena.add(crearCielo(colores, direccionSol));

    // Campo de soya: el de Blender (terreno + plantas) si cargó; si no, el procedimental de abajo.
    const recursos = campoUrls ? await cargarRecursosDelCampo(campoUrls) : null;
    let campo = null;
    if (recursos) {
        try {
            campo = crearCampo(recursos, { colores, movil, sombras });
            escena.add(campo.grupo);
        } catch (error) {
            console.warn('Campo 3D no disponible, se usa el procedimental:', error);
        }
    }

    let matas = null;
    let base = null;
    let tratadas = null;
    let columnas = 0;
    let filas = 0;
    let origen = { x: 0, z: 0 };
    let paso = { x: 1, z: 1 };
    if (!campo) {
        // Suelo con surcos hasta el horizonte.
        const suelo = new THREE.Mesh(
            new THREE.PlaneGeometry(700, 700),
            new THREE.MeshStandardMaterial({ map: texturaSuelo(colores, movil), roughness: 1 }),
        );
        suelo.rotation.x = -Math.PI / 2;
        suelo.receiveShadow = sombras;
        escena.add(suelo);

        // Cultivo en hileras: una mata por instancia, en grilla.
        paso = movil ? { x: 1.35, z: 1.7 } : { x: 0.95, z: 1.15 };
        const extension = movil ? { x: 92, z: 64 } : { x: 120, z: 84 };
        columnas = Math.floor(extension.x / paso.x);
        filas = Math.floor(extension.z / paso.z);
        origen = { x: -extension.x / 2, z: -extension.z / 2 };
        const geoMata = new THREE.IcosahedronGeometry(0.4, movil ? 0 : 1);
        geoMata.scale(1, 0.8, 1);
        geoMata.translate(0, 0.3, 0);
        matas = new THREE.InstancedMesh(geoMata, new THREE.MeshStandardMaterial({ roughness: 0.9, metalness: 0, flatShading: true }), columnas * filas);
        matas.receiveShadow = sombras;
        base = new Float32Array(columnas * filas * 3);
        tratadas = new Uint8Array(columnas * filas);
        {
            const matriz = new THREE.Matrix4();
            const cuaternion = new THREE.Quaternion();
            const escala = new THREE.Vector3();
            const posicion = new THREE.Vector3();
            const color = new THREE.Color();
            let i = 0;
            for (let f = 0; f < filas; f++) {
                for (let c = 0; c < columnas; c++) {
                    const azar = Math.sin(f * 12.9898 + c * 78.233) * 43758.5453;
                    const r = azar - Math.floor(azar);
                    posicion.set(origen.x + c * paso.x + (r - 0.5) * 0.25, 0, origen.z + f * paso.z);
                    cuaternion.setFromAxisAngle(THREE.Object3D.DEFAULT_UP, r * Math.PI * 2);
                    const s = 0.75 + r * 0.5;
                    escala.set(s, s * (0.85 + r * 0.3), s);
                    matriz.compose(posicion, cuaternion, escala);
                    matas.setMatrixAt(i, matriz);
                    color.copy(colores.cultivo).lerp(colores.cultivoClaro, r * 0.7);
                    matas.setColorAt(i, color);
                    base[i * 3] = color.r;
                    base[i * 3 + 1] = color.g;
                    base[i * 3 + 2] = color.b;
                    i++;
                }
            }
            matas.instanceMatrix.needsUpdate = true;
        }
        escena.add(matas);
    }

    // Árboles en el borde, para dar profundidad. Con el campo de Blender van más lejos
    // y con copas sin aristas, para que la niebla los deje como siluetas del horizonte.
    {
        const hayCampo = campo !== null;
        const cantidad = movil ? 24 : 60;
        const copa = new THREE.IcosahedronGeometry(2.6, hayCampo ? 2 : 1);
        if (hayCampo) {
            // Contorno irregular y estable (misma deformación en cada carga).
            const pos = copa.attributes.position;
            for (let i = 0; i < pos.count; i++) {
                const ruido = 1 + 0.16 * Math.sin(pos.getX(i) * 2.3 + pos.getZ(i) * 1.7) * Math.cos(pos.getY(i) * 2.9 + pos.getX(i));
                pos.setXYZ(i, pos.getX(i) * ruido, pos.getY(i) * ruido, pos.getZ(i) * ruido);
            }
            copa.computeVertexNormals();
        }
        copa.scale(hayCampo ? 1.5 : 1, hayCampo ? 0.62 : 0.85, hayCampo ? 1.15 : 1);
        copa.translate(0, 2.3, 0);
        const arboles = new THREE.InstancedMesh(
            copa,
            new THREE.MeshStandardMaterial({ color: colores.arbol, roughness: 0.95, flatShading: !hayCampo }),
            cantidad,
        );
        const matriz = new THREE.Matrix4();
        for (let i = 0; i < cantidad; i++) {
            const angulo = (i / cantidad) * Math.PI * 2 + Math.sin(i * 3.1) * 0.08;
            const radio = (hayCampo ? 140 : 78) + Math.abs(Math.sin(i * 7.7)) * (hayCampo ? 90 : 40);
            const s = (0.8 + Math.abs(Math.sin(i * 5.3)) * 0.9) * (hayCampo ? 2.1 : 1);
            const sy = campo ? campo.altura(Math.cos(angulo) * radio, Math.sin(angulo) * radio) : 0;
            matriz.makeScale(s, s, s).setPosition(Math.cos(angulo) * radio, sy, Math.sin(angulo) * radio);
            arboles.setMatrixAt(i, matriz);
        }
        escena.add(arboles);
    }

    // Lote de la solicitud: borde ámbar que se dibuja en el capítulo 1.
    const borde = new THREE.Group();
    {
        const material = new THREE.MeshBasicMaterial({ color: colores.ambar, transparent: true, opacity: 0.95, fog: false, toneMapped: false });
        const lados = [
            { largo: LOTE.ancho, pos: [0, LOTE.fondo / 2], rot: 0 },
            { largo: LOTE.fondo, pos: [LOTE.ancho / 2, 0], rot: Math.PI / 2 },
            { largo: LOTE.ancho, pos: [0, -LOTE.fondo / 2], rot: Math.PI },
            { largo: LOTE.fondo, pos: [-LOTE.ancho / 2, 0], rot: -Math.PI / 2 },
        ];
        for (const lado of lados) {
            const tramo = new THREE.Mesh(new THREE.BoxGeometry(lado.largo, 0.12, 0.32), material);
            // Con el campo de Blender las plantas y el relieve llegan a ~1,4 m: el borde va por encima.
            tramo.position.set(lado.pos[0], campo ? 2.1 : 1.15, lado.pos[1]);
            tramo.rotation.y = lado.rot;
            borde.add(tramo);
        }
    }
    borde.visible = false;
    escena.add(borde);

    // Marcadores de los operadores que ofertan (capítulo 2) y el elegido (capítulo 3).
    const marcadores = MARCADORES.map((punto) => {
        const grupo = new THREE.Group();
        grupo.position.copy(punto);
        const material = new THREE.MeshBasicMaterial({ color: colores.ambar.clone(), transparent: true, fog: false, toneMapped: false });
        const haz = new THREE.Mesh(
            new THREE.CylinderGeometry(0.7, 0.7, 14, 16, 1, true).translate(0, 7, 0),
            new THREE.MeshBasicMaterial({ color: colores.ambar.clone(), transparent: true, opacity: 0.18, blending: THREE.AdditiveBlending, depthWrite: false, side: THREE.DoubleSide, fog: false, toneMapped: false }),
        );
        const cabeza = new THREE.Mesh(new THREE.OctahedronGeometry(1.4, 0), material);
        cabeza.position.y = 6;
        const aro = new THREE.Mesh(new THREE.RingGeometry(1.4, 1.9, 40).rotateX(-Math.PI / 2), material);
        aro.position.y = 1.2;
        grupo.add(haz, cabeza, aro);
        grupo.visible = false;
        escena.add(grupo);
        return { grupo, material, haz, cabeza, aro };
    });

    // Enlace del operador elegido con el dron (capítulo 3): la curva sale del marcador y
    // termina en el dron, donde esté en ese instante, así que se rehace cada cuadro mientras se ve.
    const SEGMENTOS_ENLACE = 48;
    const salidaEnlace = MARCADORES[ELEGIDO].clone().setY(6);
    const controlEnlace = new THREE.Vector3();
    const curva = new THREE.QuadraticBezierCurve3(salidaEnlace, controlEnlace, new THREE.Vector3());
    const geoInicial = new THREE.TubeGeometry(curva, SEGMENTOS_ENLACE, 0.16, 6, false);
    const enlace = new THREE.Mesh(geoInicial, new THREE.MeshBasicMaterial({ color: colores.verde, transparent: true, opacity: 0.95, fog: false, toneMapped: false }));
    // Mismo número de índices en toda reconstrucción: el trazo recorta por fracción de ese total.
    const indicesEnlace = geoInicial.index.count;
    enlace.visible = false;
    escena.add(enlace);

    function trazarEnlace(destino) {
        // El arco sube en proporción a lo que recorre, para que se lea como un salto y no como una recta.
        const largo = salidaEnlace.distanceTo(destino);
        controlEnlace.copy(salidaEnlace).add(destino).multiplyScalar(0.5);
        controlEnlace.y = Math.max(salidaEnlace.y, destino.y) + 4 + largo * 0.3;
        curva.v2.copy(destino);
        const anterior = enlace.geometry;
        enlace.geometry = new THREE.TubeGeometry(curva, SEGMENTOS_ENLACE, 0.16, 6, false);
        anterior.dispose();
    }

    // Halo de llegada: rodea al dron cuando el enlace termina de trazarse.
    const llegada = new THREE.Mesh(
        new THREE.RingGeometry(2.3, 2.7, 40).rotateX(-Math.PI / 2),
        new THREE.MeshBasicMaterial({ color: colores.verde, transparent: true, opacity: 0, fog: false, toneMapped: false, depthWrite: false }),
    );
    llegada.visible = false;
    escena.add(llegada);

    // Dron: el de Blender si existe; si no, el procedimental.
    const dron = (modeloUrl && (await cargarDronGlb(modeloUrl, { sombras }))) || crearDronProcedimental(colores, { sombras });
    escena.add(dron.objeto);

    // Rocío de aspersión.
    const cantidadGotas = movil ? 550 : 1700;
    const posiciones = new Float32Array(cantidadGotas * 3).fill(-200);
    const velocidades = new Float32Array(cantidadGotas * 3);
    const vidas = Float32Array.from({ length: cantidadGotas }, () => Math.random() * 1.5);
    const geoGotas = new THREE.BufferGeometry();
    geoGotas.setAttribute('position', new THREE.BufferAttribute(posiciones, 3));
    const gotas = new THREE.Points(
        geoGotas,
        new THREE.PointsMaterial({ color: colores.rocio, map: texturaGota(), size: movil ? 0.22 : 0.16, transparent: true, opacity: 0.4, depthWrite: false, sizeAttenuation: true }),
    );
    gotas.frustumCulled = false;
    escena.add(gotas);

    contenedor.appendChild(renderer.domElement);

    // Estado de la animación.
    let avanceObjetivo = 0;
    let avance = 0;
    let anterior = performance.now();
    let tiempo = Math.random() * 30;
    let cuadro = 0;
    let activo = true;
    let visible = true;
    let lista = false;
    let acumulado = 0;
    // Vigilancia de rendimiento, por ventanas de 2 s visibles (se descartan los
    // primeros cuadros, donde el navegador aún compila y sube texturas): bajo
    // ~24 cuadros por segundo se baja el detalle un nivel (1: sin plantas
    // completas y sin resolución extra; 2: alcance corto y menos gotas); si aun
    // en el nivel 2 no llega a ~10, la escena se retira sola y queda la imagen
    // de respaldo.
    const CUADROS_DE_CALENTAMIENTO = 20;
    let nivelDeDetalle = 0;
    let cuadrosMedidos = 0;
    let tiempoMedido = 0;
    let cuadrosVistos = 0;
    let fraccionDeGotas = 1;
    const intervalo = movil ? 1 / 30 : 0;

    function bajarDetalle() {
        nivelDeDetalle++;
        campo?.bajarDetalle(nivelDeDetalle);
        renderer.setPixelRatio(nivelDeDetalle === 1 ? 1 : 0.8);
        if (nivelDeDetalle >= 2) {
            fraccionDeGotas = 0.5;
        }
        ajustarTamano();
    }

    function vigilarRendimiento(real) {
        // Un cuadro de más de 0,25 s es una pausa (pestaña dormida), no lentitud.
        if (++cuadrosVistos <= CUADROS_DE_CALENTAMIENTO || real > 0.25) {
            return false;
        }
        cuadrosMedidos++;
        tiempoMedido += real;
        if (tiempoMedido < 2) {
            return false;
        }
        const cuadrosPorSegundo = cuadrosMedidos / tiempoMedido;
        cuadrosMedidos = 0;
        tiempoMedido = 0;
        if (nivelDeDetalle >= 2) {
            return cuadrosPorSegundo < 10;
        }
        if (cuadrosPorSegundo < 24) {
            bajarDetalle();
        }
        return false;
    }

    const posDron = new THREE.Vector3();
    const posPrevia = new THREE.Vector3();
    const velocidad = new THREE.Vector3();
    const salida = new THREE.Vector3();
    const posCamara = new THREE.Vector3();
    const miraCamara = new THREE.Vector3();
    const auxA = new THREE.Vector3();
    const auxB = new THREE.Vector3();
    const auxC = new THREE.Vector3();
    const auxD = new THREE.Vector3();
    const distancia = new THREE.Vector3();
    const colorAux = new THREE.Color();
    let hayTratadas = false;

    function trayectoria(t, destino) {
        // Movimiento más suave y leve del dron: oscilación suave (easing aplicado a la trayectoria)
        const x = Math.sin(t * 0.12) * 15;  // Movimiento lateral más suave (antes era 0.16)
        const y = 3.3 + Math.sin(t * 0.9) * 0.06;  // Altura con oscilación muy leve
        const z = Math.sin(t * 0.05 + 0.6) * 9 + Math.cos(t * 0.08) * 2;  // Movimiento adelante/atrás más suave
        return destino.set(x, y, z);
    }

    function toma(indice, destinoPos, destinoMira) {
        const k = TOMAS[indice];
        destinoPos.fromArray(k.pos);
        destinoMira.fromArray(k.mira);
        if (k.seguir) {
            // Relativa al dron, girada con su rumbo para que siempre se vea de lado.
            const rumbo = dron.objeto.rotation.y;
            destinoPos.applyAxisAngle(THREE.Object3D.DEFAULT_UP, rumbo * 0.35).add(posDron);
            destinoMira.add(posDron);
        }
        if (k.entre) {
            // El dron vuela por todo el lote: la toma sigue el punto medio con el marcador, desplazado
            // para que ambos queden en la parte libre de la pantalla (a la derecha de la tarjeta).
            destinoPos.sub(destinoMira).multiplyScalar(1.2);
            destinoMira.copy(MARCADORES[ELEGIDO]).add(posDron).multiplyScalar(0.5);
            destinoMira.y = 1;
            if (!movil) {
                destinoMira.x -= 5.5;
                destinoMira.z += 7;
            }
            destinoPos.add(destinoMira);
        }
        if (movil && k.seguir) {
            // Pantalla vertical: el dron arriba del texto de la portada.
            destinoMira.y -= 2.4;
        }
        if (movil) {
            // Pantalla vertical: un poco más lejos para que entre el dron completo.
            distancia.copy(destinoPos).sub(destinoMira).multiplyScalar(1.3);
            destinoPos.copy(destinoMira).add(distancia);
        }
    }

    function ubicarCamara(dt) {
        if (modo === 'fondo') {
            const angulo = tiempo * 0.05;
            posCamara.set(Math.cos(angulo) * 11, 3.2, Math.sin(angulo) * 11).add(posDron);
            miraCamara.copy(posDron);
            camara.position.lerp(posCamara, 1 - Math.exp(-dt * 2));
            camara.lookAt(miraCamara);
            return;
        }

        const i = Math.min(TOMAS.length - 2, Math.floor(avance));
        const f = suave(0, 1, avance - i);
        toma(i, auxA, auxB);
        toma(i + 1, auxC, auxD);
        posCamara.copy(auxA).lerp(auxC, f);
        miraCamara.copy(auxB).lerp(auxD, f);
        camara.position.lerp(posCamara, 1 - Math.exp(-dt * 5));
        camara.lookAt(miraCamara);
    }

    /*
     * El scroll solo elige a qué estado va cada elemento; el movimiento lo pone el
     * tiempo. Así, si la persona se detiene a leer un capítulo, la línea del
     * acuerdo, el lote y los marcadores terminan de dibujarse solos en lugar de
     * quedar a medias, y si cambia de dirección a mitad, vuelven desde donde van.
     * Entrar es más lento que salir (se explica al entrar, se despeja al salir).
     */
    const salidaRapida = 0.3;
    const transiciones = {
        lote: crearTransicion(0.8),
        loteAtenuado: crearTransicion(0.8),
        eleccion: crearTransicion(0.6),
        enlace: crearTransicion(1.2),
        salida: crearTransicion(0.6),
        rocioInicio: crearTransicion(0.7),
        rocioFinal: crearTransicion(0.7),
        marcadores: marcadores.map(() => crearTransicion(0.55)),
    };

    function relato(dt) {
        if (modo !== 'relato') {
            return { rocio: 1, tratar: false };
        }
        const p = avance;
        const t = transiciones;

        // Objetivos según el capítulo; el retardo escalona los marcadores.
        t.lote.ir(p > 0.5 ? 1 : 0, 0);
        t.loteAtenuado.ir(p > 3.7 ? 1 : 0, 0);
        marcadores.forEach((_, i) => t.marcadores[i].ir(p > 1.4 ? 1 : 0, p > 1.4 ? i * 0.12 : 0));
        t.eleccion.ir(p > 2.6 ? 1 : 0, 0);
        t.enlace.ir(p > 2.7 && p < 3.5 ? 1 : 0, 0);
        // En el último capítulo solo queda el dron fumigando: fuera línea, halo y marcadores.
        t.salida.ir(p > 3.5 ? 1 : 0, 0);
        t.rocioInicio.ir(p > 0.45 ? 1 : 0, 0);
        t.rocioFinal.ir(p > 3.4 ? 1 : 0, 0);

        const dibujo = t.lote.avanzar(dt, salidaRapida);
        borde.visible = dibujo > 0.001;
        borde.scale.setScalar(0.6 + dibujo * 0.4);
        const atenuado = t.loteAtenuado.avanzar(dt, salidaRapida);
        borde.children.forEach((tramo) => {
            tramo.material.opacity = dibujo * (1 - atenuado * 0.6);
        });

        const eleccion = t.eleccion.avanzar(dt, salidaRapida);
        const salida = t.salida.avanzar(dt, salidaRapida);
        marcadores.forEach((m, i) => {
            const aparicion = t.marcadores[i].avanzar(dt, salidaRapida);
            const elegido = i === ELEGIDO;
            const opacidad = aparicion * (elegido ? 1 : 1 - eleccion * 0.85) * (1 - salida);
            m.grupo.visible = opacidad > 0.01;
            m.grupo.scale.setScalar(0.4 + aparicion * 0.6);
            m.material.opacity = opacidad;
            m.haz.material.opacity = opacidad * 0.35;
            if (elegido) {
                m.material.color.copy(colores.ambar).lerp(colores.verde, eleccion);
                m.haz.material.color.copy(m.material.color);
            }
            m.cabeza.rotation.y = tiempo * 1.2 + i;
            m.cabeza.position.y = 6 + Math.sin(tiempo * 2 + i) * 0.35;
            const pulso = 1 + ((tiempo * 0.8 + i * 0.3) % 1) * 0.6;
            m.aro.scale.set(pulso, 1, pulso);
        });

        // La línea del acuerdo se traza completa hasta el lote, con o sin scroll.
        const trazo = t.enlace.avanzar(dt, salidaRapida);
        enlace.visible = trazo > 0.01;
        if (enlace.visible) {
            trazarEnlace(auxA.copy(posDron).setY(posDron.y + 0.3));
            enlace.geometry.setDrawRange(0, Math.floor((indicesEnlace * trazo) / 3) * 3);
        }
        const llegando = suave(0.85, 1, trazo);
        llegada.visible = llegando > 0.01;
        llegada.material.opacity = llegando * (1 - salida);
        llegada.scale.setScalar(1 + ((tiempo * 0.8) % 1) * 0.6);
        llegada.position.copy(posDron);

        const rocioInicio = t.rocioInicio.avanzar(dt, salidaRapida);
        const rocioFinal = t.rocioFinal.avanzar(dt, salidaRapida);
        return {
            rocio: Math.max(1 - rocioInicio, rocioFinal),
            tratar: p > 3.25,
        };
    }

    function tratarHileras(activar) {
        if (campo) {
            // Campo de Blender: el dron pinta la máscara de «protegido» por donde pasa.
            if (activar) {
                campo.pintar(posDron.x, posDron.z, 2.2);
            } else {
                campo.limpiar();
            }
            return;
        }
        if (!activar) {
            if (hayTratadas) {
                tratadas.fill(0);
                for (let i = 0; i < tratadas.length; i++) {
                    colorAux.setRGB(base[i * 3], base[i * 3 + 1], base[i * 3 + 2]);
                    matas.setColorAt(i, colorAux);
                }
                matas.instanceColor.needsUpdate = true;
                hayTratadas = false;
            }
            return;
        }
        const radio = 1.5;
        const c0 = Math.max(0, Math.floor((posDron.x - radio - origen.x) / paso.x));
        const c1 = Math.min(columnas - 1, Math.ceil((posDron.x + radio - origen.x) / paso.x));
        const f0 = Math.max(0, Math.floor((posDron.z - radio - origen.z) / paso.z));
        const f1 = Math.min(filas - 1, Math.ceil((posDron.z + radio - origen.z) / paso.z));
        let cambio = false;
        for (let f = f0; f <= f1; f++) {
            for (let c = c0; c <= c1; c++) {
                const i = f * columnas + c;
                if (tratadas[i]) {
                    continue;
                }
                tratadas[i] = 1;
                colorAux.setRGB(base[i * 3], base[i * 3 + 1], base[i * 3 + 2]).lerp(colores.tratado, 0.9);
                matas.setColorAt(i, colorAux);
                cambio = true;
            }
        }
        if (cambio) {
            matas.instanceColor.needsUpdate = true;
            hayTratadas = true;
        }
    }

    function rociar(dt, intensidad) {
        const activas = Math.floor(cantidadGotas * intensidad * fraccionDeGotas);
        const boquillas = dron.boquillas;
        for (let i = 0; i < cantidadGotas; i++) {
            const j = i * 3;
            vidas[i] -= dt;
            if (vidas[i] <= 0 || posiciones[j + 1] < (campo ? campo.altura(posiciones[j], posiciones[j + 2]) : 0) + 0.35) {
                if (i >= activas) {
                    posiciones[j + 1] = -200;
                    vidas[i] = 1;
                    continue;
                }
                boquillas[i % boquillas.length].getWorldPosition(salida);
                posiciones[j] = salida.x + (Math.random() - 0.5) * 0.15;
                posiciones[j + 1] = salida.y;
                posiciones[j + 2] = salida.z + (Math.random() - 0.5) * 0.15;
                velocidades[j] = (Math.random() - 0.5) * 2.2 - velocidad.x * 0.3;
                velocidades[j + 1] = -1.6 - Math.random() * 1.8;
                velocidades[j + 2] = (Math.random() - 0.5) * 2.2 - velocidad.z * 0.3;
                vidas[i] = 0.6 + Math.random() * 0.9;
                continue;
            }
            // Arrastre del aire y viento suave.
            velocidades[j] = velocidades[j] * (1 - dt * 1.5) + dt * 0.6;
            velocidades[j + 1] -= dt * 1.2;
            velocidades[j + 2] *= 1 - dt * 1.5;
            posiciones[j] += velocidades[j] * dt;
            posiciones[j + 1] += velocidades[j + 1] * dt;
            posiciones[j + 2] += velocidades[j + 2] * dt;
        }
        geoGotas.attributes.position.needsUpdate = true;
    }

    function ajustarTamano() {
        const ancho = contenedor.clientWidth || window.innerWidth;
        const alto = contenedor.clientHeight || window.innerHeight;
        renderer.setSize(ancho, alto, false);
        camara.aspect = ancho / alto;
        camara.fov = camara.aspect < 0.8 ? 62 : 45;
        camara.updateProjectionMatrix();
    }

    function cuadroDeAnimacion(ahora) {
        if (!activo) {
            return;
        }
        cuadro = requestAnimationFrame(cuadroDeAnimacion);
        const real = (ahora - anterior) / 1000;
        const dt = Math.min(0.05, real);
        anterior = ahora;
        if (lista && vigilarRendimiento(real)) {
            api.destruir();
            return;
        }
        acumulado += dt;
        if (acumulado < intervalo) {
            return;
        }
        const delta = Math.max(dt, acumulado);
        acumulado = 0;
        tiempo += delta;

        avance += (avanceObjetivo - avance) * (1 - Math.exp(-delta * 4));

        posPrevia.copy(posDron);
        trayectoria(tiempo, posDron);
        velocidad.copy(posDron).sub(posPrevia).divideScalar(Math.max(delta, 1e-3));
        dron.objeto.position.copy(posDron);
        const rumbo = Math.atan2(velocidad.x, velocidad.z);
        dron.objeto.rotation.y = rumbo;
        const rapidez = Math.hypot(velocidad.x, velocidad.z);
        dron.objeto.rotation.x = Math.min(0.22, rapidez * 0.05);
        for (const rotor of dron.rotores) {
            rotor.rotation.y += delta * 38;
        }

        if (sombras) {
            sol.target.position.copy(posDron);
            sol.position.copy(direccionSol).multiplyScalar(60).add(posDron);
        }

        const estado = relato(delta);
        tratarHileras(estado.tratar);
        rociar(delta, estado.rocio);
        ubicarCamara(delta);
        campo?.actualizar(camara, posDron);

        renderer.render(escena, camara);

        if (!lista) {
            lista = true;
            contenedor.classList.add('ag-escena--lista');
        }
    }

    function reanudar() {
        if (activo && visible && !document.hidden && !cuadro) {
            anterior = performance.now();
            cuadro = requestAnimationFrame(cuadroDeAnimacion);
        }
    }

    function pausar() {
        cancelAnimationFrame(cuadro);
        cuadro = 0;
    }

    const observadorTamano = new ResizeObserver(ajustarTamano);
    observadorTamano.observe(contenedor);
    const observadorVista = new IntersectionObserver(([entrada]) => {
        visible = entrada.isIntersecting;
        if (visible) {
            reanudar();
        } else {
            pausar();
        }
    });
    observadorVista.observe(contenedor);
    const alCambiarPestana = () => (document.hidden ? pausar() : reanudar());
    document.addEventListener('visibilitychange', alCambiarPestana);

    ajustarTamano();
    // Primera ubicación de la cámara sin transición.
    trayectoria(tiempo, posDron);
    dron.objeto.position.copy(posDron);
    toma(0, camara.position, miraCamara);
    if (modo === 'fondo') {
        camara.position.set(11, 3.2, 0).add(posDron);
    }
    camara.lookAt(modo === 'fondo' ? posDron : miraCamara);

    // Compila los sombreadores antes del primer cuadro (en paralelo, sin bloquear la
    // página) y coloca las plantas de la primera toma; así el arranque no da un tirón
    // que el vigilante de rendimiento confunda con un equipo lento.
    campo?.actualizar(camara, posDron);
    try {
        await renderer.compileAsync(escena, camara);
    } catch {
        // Sin compilación previa, se compilan en el primer cuadro.
    }
    anterior = performance.now();
    reanudar();

    // Contexto WebGL perdido (memoria de vídeo agotada, cambio de GPU): se retira la
    // escena y queda la imagen de respaldo en lugar de un lienzo en blanco.
    renderer.domElement.addEventListener('webglcontextlost', (evento) => {
        evento.preventDefault();
        api.destruir();
    });

    const api = {
        /**
         * @param {number} valor avance del relato, de 0 a 4
         * @param {{ inmediato?: boolean }} [opciones] `inmediato`: salta sin recorrer los capítulos
         *   intermedios (el carrusel del acceso, al volver del último al primero); la cámara
         *   igual llega con su propio suavizado.
         */
        fijarAvance(valor, { inmediato = false } = {}) {
            avanceObjetivo = Math.min(4, Math.max(0, valor));
            if (inmediato) {
                avance = avanceObjetivo;
            }
        },
        /** Para QA: carga de dibujo del último cuadro y nivel de detalle vigente. */
        diagnostico() {
            const { calls, triangles } = renderer.info.render;
            return { nivelDeDetalle, llamadas: calls, triangulos: triangles, pixeles: renderer.getPixelRatio() };
        },
        destruir() {
            if (!activo) {
                return;
            }
            activo = false;
            pausar();
            observadorTamano.disconnect();
            observadorVista.disconnect();
            document.removeEventListener('visibilitychange', alCambiarPestana);
            escena.traverse((objeto) => {
                objeto.geometry?.dispose();
                const materiales = Array.isArray(objeto.material) ? objeto.material : [objeto.material];
                materiales.forEach((m) => {
                    m?.map?.dispose();
                    m?.dispose();
                });
            });
            campo?.liberar();
            renderer.dispose();
            renderer.domElement.remove();
            contenedor.classList.remove('ag-escena--lista');
        },
    };

    return api;
}
