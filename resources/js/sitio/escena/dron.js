/**
 * Dron agrícola de la escena del sitio: el modelo de Blender si existe, o uno
 * procedimental mientras tanto.
 *
 * Contrato del modelo de Blender (`public/modelos/dron.glb`, glTF binario):
 * - Y hacia arriba, frente hacia +Z (lo que el exportador glTF de Blender deja
 *   con «+Y Up» activado) y origen en el centro del cuerpo.
 * - La escala no importa: se normaliza a la envergadura del procedimental.
 * - Hélices: objetos cuyo nombre empieza con `rotor` (giran sobre su eje Y local).
 * - Boquillas: objetos (pueden ser vacíos) cuyo nombre empieza con `boquilla`;
 *   de ahí sale el rocío. Sin boquillas, el rocío sale de debajo del cuerpo.
 * - Materiales PBR (Principled BSDF). Mantener el archivo por debajo de ~1,5 MB
 *   (texturas de 1K, sin animaciones); la escena no usa Draco.
 *
 * Las dos funciones devuelven lo mismo: `{ objeto, rotores, boquillas }`.
 */
import * as THREE from 'three';

/** Envergadura (de punta a punta de hélice) en unidades de la escena. */
export const ENVERGADURA = 3.4;

/**
 * @param {Record<string, THREE.Color>} colores
 * @param {{ sombras: boolean }} opciones
 */
export function crearDronProcedimental(colores, { sombras }) {
    const objeto = new THREE.Group();
    objeto.name = 'dron';

    // Colores más desaturados y realistas para aspecto agrícola profesional
    const colorCuerpoReal = new THREE.Color(colores.dronCuerpo).multiplyScalar(0.95).lerp(new THREE.Color(0.4, 0.4, 0.4), 0.1);
    const colorBrazoReal = new THREE.Color(colores.dronBrazo).multiplyScalar(0.9);

    const cuerpo = new THREE.MeshStandardMaterial({ color: colorCuerpoReal, roughness: 0.5, metalness: 0.3 });
    const brazo = new THREE.MeshStandardMaterial({ color: colorBrazoReal, roughness: 0.65, metalness: 0.35 });
    const acento = new THREE.MeshStandardMaterial({ color: colores.ambar, roughness: 0.55, emissive: colores.ambar, emissiveIntensity: 0.08 });
    const tanque = new THREE.MeshStandardMaterial({ color: colores.tanque, roughness: 0.3, metalness: 0, transparent: true, opacity: 0.88 });
    const helice = new THREE.MeshStandardMaterial({ color: colorCuerpoReal, roughness: 0.5, transparent: true, opacity: 0.8 });
    const disco = new THREE.MeshBasicMaterial({ color: colores.rocio, transparent: true, opacity: 0.09, depthWrite: false, side: THREE.DoubleSide });

    // Cuerpo: cápsula achatada con una franja ámbar de marca.
    const casco = new THREE.Mesh(new THREE.CapsuleGeometry(0.34, 0.7, 6, 14), cuerpo);
    casco.rotation.x = Math.PI / 2;
    casco.scale.set(1.15, 1, 0.7);
    objeto.add(casco);

    const franja = new THREE.Mesh(new THREE.BoxGeometry(0.72, 0.06, 0.5), acento);
    franja.position.set(0, 0.24, 0.1);
    objeto.add(franja);

    // Tanque de producto debajo del cuerpo.
    const deposito = new THREE.Mesh(new THREE.CylinderGeometry(0.3, 0.24, 0.55, 18), tanque);
    deposito.position.set(0, -0.38, 0);
    objeto.add(deposito);

    // Seis brazos con motor y hélice (hexacóptero, como un Agras).
    const rotores = [];
    const largoBrazo = ENVERGADURA / 2 - 0.55;
    const geoBrazo = new THREE.CylinderGeometry(0.045, 0.05, largoBrazo, 8);
    geoBrazo.rotateZ(Math.PI / 2);
    geoBrazo.translate(largoBrazo / 2, 0, 0);
    const geoMotor = new THREE.CylinderGeometry(0.09, 0.1, 0.16, 12);
    const geoPala = new THREE.BoxGeometry(1.0, 0.012, 0.09);
    const geoDisco = new THREE.CircleGeometry(0.52, 28);
    geoDisco.rotateX(-Math.PI / 2);

    for (let i = 0; i < 6; i++) {
        const angulo = (i / 6) * Math.PI * 2 + Math.PI / 6;
        const soporte = new THREE.Group();
        soporte.rotation.y = angulo;
        objeto.add(soporte);

        soporte.add(new THREE.Mesh(geoBrazo, brazo));

        const motor = new THREE.Mesh(geoMotor, cuerpo);
        motor.position.set(largoBrazo, 0.06, 0);
        soporte.add(motor);

        const rotor = new THREE.Group();
        rotor.name = `rotor_${i}`;
        rotor.position.set(largoBrazo, 0.16, 0);
        rotor.add(new THREE.Mesh(geoPala, helice));
        const pala2 = new THREE.Mesh(geoPala, helice);
        pala2.rotation.y = Math.PI / 2;
        rotor.add(pala2);
        rotor.add(new THREE.Mesh(geoDisco, disco));
        soporte.add(rotor);
        rotores.push(rotor);
    }

    // Tren de aterrizaje: dos patines.
    const geoPata = new THREE.CylinderGeometry(0.025, 0.025, 0.6, 6);
    const geoPatin = new THREE.CylinderGeometry(0.03, 0.03, 1.1, 6);
    geoPatin.rotateX(Math.PI / 2);
    for (const lado of [-1, 1]) {
        for (const frente of [-1, 1]) {
            const pata = new THREE.Mesh(geoPata, brazo);
            pata.position.set(lado * 0.35, -0.45, frente * 0.3);
            pata.rotation.z = lado * 0.25;
            objeto.add(pata);
        }
        const patin = new THREE.Mesh(geoPatin, brazo);
        patin.position.set(lado * 0.42, -0.74, 0);
        objeto.add(patin);
    }

    // Barra de aspersión con cuatro boquillas.
    const barra = new THREE.Mesh(new THREE.CylinderGeometry(0.025, 0.025, 2.2, 6), brazo);
    barra.rotation.z = Math.PI / 2;
    barra.position.set(0, -0.62, -0.15);
    objeto.add(barra);

    const boquillas = [];
    const geoBoquilla = new THREE.ConeGeometry(0.04, 0.09, 8);
    for (const x of [-0.95, -0.32, 0.32, 0.95]) {
        const boquilla = new THREE.Mesh(geoBoquilla, acento);
        boquilla.name = 'boquilla';
        boquilla.position.set(x, -0.68, -0.15);
        boquilla.rotation.x = Math.PI;
        objeto.add(boquilla);
        boquillas.push(boquilla);
    }

    objeto.traverse((hijo) => {
        if (hijo.isMesh) {
            hijo.castShadow = sombras && hijo.material !== disco;
        }
    });

    return { objeto, rotores, boquillas };
}

/**
 * Carga el modelo de Blender. La vista solo pasa la URL si el archivo existe en
 * `public/`; si no se pudo leer, devuelve `null` y la escena sigue con el
 * procedimental.
 *
 * @param {string} url
 * @param {{ sombras: boolean }} opciones
 */
export async function cargarDronGlb(url, { sombras }) {
    try {
        const { GLTFLoader } = await import('three/addons/loaders/GLTFLoader.js');
        const gltf = await new GLTFLoader().loadAsync(url);
        const modelo = gltf.scene;

        // Normaliza la envergadura y centra el modelo en su origen.
        const caja = new THREE.Box3().setFromObject(modelo);
        const tamano = caja.getSize(new THREE.Vector3());
        const escala = ENVERGADURA / Math.max(tamano.x, tamano.z, 0.001);
        modelo.scale.setScalar(escala);
        const centro = caja.getCenter(new THREE.Vector3()).multiplyScalar(escala);
        modelo.position.sub(centro);

        const objeto = new THREE.Group();
        objeto.name = 'dron';
        objeto.add(modelo);

        const rotores = [];
        const boquillas = [];
        modelo.traverse((hijo) => {
            const nombre = (hijo.name || '').toLowerCase();
            if (nombre.startsWith('rotor')) {
                rotores.push(hijo);
            } else if (nombre.startsWith('boquilla')) {
                boquillas.push(hijo);
            }
            if (hijo.isMesh) {
                hijo.castShadow = sombras;
            }
        });

        if (boquillas.length === 0) {
            const salida = new THREE.Object3D();
            salida.position.set(0, -0.6, 0);
            objeto.add(salida);
            boquillas.push(salida);
        }

        return { objeto, rotores, boquillas };
    } catch {
        return null;
    }
}
