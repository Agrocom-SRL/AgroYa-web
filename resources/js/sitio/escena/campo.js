/**
 * Campo de soya de la escena del sitio: el terreno y las plantas de Blender
 * (`public/modelos/terreno.glb` y `soya.glb`) con el estado «estresado → protegido»
 * que el relato cambia al paso del dron.
 *
 * Cómo se mantiene liviano:
 * - El terreno de Blender cubre 140×100 m; fuera de él, un suelo grande con el
 *   mismo material llega al horizonte.
 * - Lejos de la cámara el cultivo no son plantas: es un sombreador que dibuja
 *   el dosel en hileras (se desvanece a un tono medio con la distancia, para
 *   que no parpadee). Las plantas reales de soya (instancias) solo se dibujan
 *   alrededor de la cámara y dentro de su campo de visión: modelo completo
 *   muy cerca, modelo reducido (LOD1) a media distancia.
 * - El estado del cultivo es una máscara (textura de 0,5 m por celda) que el
 *   dron «pinta» al pasar; la leen el suelo, el dosel y cada hoja.
 *
 * Contrato de los archivos (los genera `tools/blender/construir_escena.py`):
 * - `terreno.glb`: una malla (`terreno_web`), x ±70, z ±50, y arriba, malla
 *   regular de 1,25 m, UV en cuartos de metro (se repite cada 4 m).
 * - `soya.glb`: grupos `soya_v6_var{N}` (LOD0) y `soya_v6_var{N}_lod1`, cada uno
 *   con dos mallas: tallo y hoja (en ese orden); plantas de ~0,3 m con el
 *   origen al pie.
 * - Una textura de la hoja estresada con el mismo UV que la de la hoja sana.
 */
import * as THREE from 'three';

const AREA = { x0: -70, z0: -50, ancho: 140, fondo: 100 };
const CELDA = 0.5;
const PASO_FILA = 0.5;
const ESCALA_PLANTA = 1.5;
const BORDE_SUAVE = 10;

const suave = (a, b, x) => {
    const t = Math.min(1, Math.max(0, (x - a) / (b - a)));
    return t * t * (3 - 2 * t);
};

/** Número pseudoaleatorio estable por celda (0..1). */
function azar(i, j, semilla) {
    const s = Math.sin(i * 127.1 + j * 311.7 + semilla * 74.7) * 43758.5453;
    return s - Math.floor(s);
}

/**
 * Descarga los tres archivos en paralelo. Si cualquiera falla, la escena sigue
 * con el campo procedimental.
 *
 * @param {{ terrenoUrl: string, soyaUrl: string, estresUrl: string }} urls
 */
export async function cargarRecursosDelCampo({ terrenoUrl, soyaUrl, estresUrl }) {
    try {
        const { GLTFLoader } = await import('three/addons/loaders/GLTFLoader.js');
        const cargador = new GLTFLoader();
        const [terreno, soya, estres] = await Promise.all([
            cargador.loadAsync(terrenoUrl),
            cargador.loadAsync(soyaUrl),
            new THREE.TextureLoader().loadAsync(estresUrl),
        ]);
        // Mismo sentido de UV que las texturas de glTF.
        estres.flipY = false;
        estres.colorSpace = THREE.SRGBColorSpace;
        estres.needsUpdate = true;
        return { terreno, soya, estres };
    } catch {
        return null;
    }
}

const GLSL_RUIDO = /* glsl */ `
    float ag_hash(vec2 p) {
        return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453);
    }
    float ag_ruido(vec2 p) {
        vec2 i = floor(p);
        vec2 f = fract(p);
        f = f * f * (3.0 - 2.0 * f);
        return mix(mix(ag_hash(i), ag_hash(i + vec2(1.0, 0.0)), f.x),
                   mix(ag_hash(i + vec2(0.0, 1.0)), ag_hash(i + vec2(1.0, 1.0)), f.x), f.y);
    }
`;

/**
 * @param {{ terreno: object, soya: object, estres: THREE.Texture }} recursos
 * @param {{ colores: Record<string, THREE.Color>, movil: boolean, sombras: boolean }} opciones
 */
export function crearCampo(recursos, { colores, movil, sombras }) {
    const grupo = new THREE.Group();
    grupo.name = 'campo';

    // ───────────── Máscara del estado del cultivo (0 estresado, 1 protegido) ─────────────
    const columnasMascara = Math.round(AREA.ancho / CELDA);
    const filasMascara = Math.round(AREA.fondo / CELDA);
    const datosMascara = new Uint8Array(columnasMascara * filasMascara);
    const mascara = new THREE.DataTexture(datosMascara, columnasMascara, filasMascara, THREE.RedFormat, THREE.UnsignedByteType);
    mascara.minFilter = THREE.LinearFilter;
    mascara.magFilter = THREE.LinearFilter;
    mascara.wrapS = THREE.ClampToEdgeWrapping;
    mascara.wrapT = THREE.ClampToEdgeWrapping;
    mascara.needsUpdate = true;
    let hayPintado = false;

    const uniformes = {
        uMascara: { value: mascara },
        uArea: { value: new THREE.Vector4(AREA.x0, AREA.z0, AREA.ancho, AREA.fondo) },
        uPolvo: { value: colores.sueloSeco },
        uSano: { value: colores.cultivoProtegido },
        uEstres: { value: colores.cultivoEstres },
        uDosel: { value: new THREE.Vector2(6, 15) },
        uMapaEstres: { value: recursos.estres },
    };

    // ───────────── Terreno (relieve de Blender, que se apaga hacia el borde) ─────────────
    const malla = recursos.terreno.scene.getObjectByName('terreno_web') ?? recursos.terreno.scene.children[0];
    const geometria = malla.geometry;
    const posiciones = geometria.attributes.position;
    const pasoMalla = 1.25;
    const columnasAlt = Math.round(AREA.ancho / pasoMalla) + 1;
    const filasAlt = Math.round(AREA.fondo / pasoMalla) + 1;
    const alturas = new Float32Array(columnasAlt * filasAlt);
    for (let i = 0; i < posiciones.count; i++) {
        const x = posiciones.getX(i);
        const z = posiciones.getZ(i);
        // Hacia el borde el relieve baja a 0, para empalmar con el suelo lejano sin escalón.
        const y = posiciones.getY(i) * suave(0, BORDE_SUAVE, Math.min(AREA.ancho / 2 - Math.abs(x), AREA.fondo / 2 - Math.abs(z)));
        posiciones.setY(i, y);
        const ix = Math.round((x - AREA.x0) / pasoMalla);
        const iz = Math.round((z - AREA.z0) / pasoMalla);
        alturas[iz * columnasAlt + ix] = y;
    }
    posiciones.needsUpdate = true;
    geometria.computeVertexNormals();

    /** Altura del suelo en (x, z), interpolada de la malla. */
    function altura(x, z) {
        const fx = Math.min(columnasAlt - 1.001, Math.max(0, (x - AREA.x0) / pasoMalla));
        const fz = Math.min(filasAlt - 1.001, Math.max(0, (z - AREA.z0) / pasoMalla));
        const ix = Math.floor(fx);
        const iz = Math.floor(fz);
        const tx = fx - ix;
        const tz = fz - iz;
        const a = alturas[iz * columnasAlt + ix];
        const b = alturas[iz * columnasAlt + ix + 1];
        const c = alturas[(iz + 1) * columnasAlt + ix];
        const d = alturas[(iz + 1) * columnasAlt + ix + 1];
        return (a * (1 - tx) + b * tx) * (1 - tz) + (c * (1 - tx) + d * tx) * tz;
    }

    const texturaTierra = malla.material.map;
    const normalTierra = malla.material.normalMap;
    for (const textura of [texturaTierra, normalTierra]) {
        if (textura) {
            textura.wrapS = THREE.RepeatWrapping;
            textura.wrapT = THREE.RepeatWrapping;
            textura.anisotropy = movil ? 2 : 8;
        }
    }

    const materialSuelo = new THREE.MeshStandardMaterial({ map: texturaTierra, normalMap: normalTierra, roughness: 1, metalness: 0 });
    materialSuelo.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, uniformes);
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', '#include <common>\nvarying vec2 vXZ;')
            .replace('#include <project_vertex>', '#include <project_vertex>\nvXZ = (modelMatrix * vec4(transformed, 1.0)).xz;');
        shader.fragmentShader = shader.fragmentShader
            .replace('#include <common>', `#include <common>
                varying vec2 vXZ;
                uniform sampler2D uMascara;
                uniform vec4 uArea;
                uniform vec3 uPolvo;
                uniform vec3 uSano;
                uniform vec3 uEstres;
                uniform vec2 uDosel;
                ${GLSL_RUIDO}`)
            .replace('#include <map_fragment>', `#include <map_fragment>
                float protegido = smoothstep(0.2, 0.8, texture2D(uMascara, (vXZ - uArea.xy) / uArea.zw).r);
                // Tierra: polvorienta y clara si no la han tratado; oscura y húmeda si sí.
                vec3 tierra = diffuseColor.rgb;
                vec3 suelo = mix(mix(tierra, uPolvo, 0.72), tierra * 0.6, protegido);
                // Dosel visto desde lejos: hileras cada 0,5 m que se funden a un tono medio.
                float cresta = abs(fract(vXZ.x / 0.5) - 0.5) * 2.0;
                float fusion = clamp(fwidth(vXZ.x) / 0.18, 0.0, 1.0);
                float ancho = 0.12 + 0.28 * ag_ruido(vec2(floor(vXZ.x / 0.5), floor(vXZ.y / 6.0)));
                float hilera = mix(smoothstep(ancho, 0.9, cresta), 0.75, fusion);
                float variacion = ag_ruido(vXZ * 0.3) * 0.3 + ag_ruido(vXZ * 1.7) * 0.3 + ag_ruido(vXZ * 7.0) * 0.4;
                vec3 follaje = mix(uEstres, uSano, protegido);
                float distancia = length(vViewPosition);
                // Las hileras se notan de cerca y se desvanecen con la distancia, como en un cultivo cerrado.
                float profundidad = mix(0.4, 0.2, smoothstep(15.0, 140.0, distancia));
                vec3 dosel = follaje * 1.2 * (1.0 - profundidad * (1.0 - hilera)) * (1.0 + 1.9 * (variacion - 0.5));
                diffuseColor.rgb = mix(suelo, dosel, smoothstep(uDosel.x, uDosel.y, distancia));`)
            // Bajo el dosel no hay surcos a la vista: el relieve de la tierra se apaga con la distancia.
            .replace('#include <normal_fragment_maps>', `#include <normal_fragment_maps>
                normal = normalize(mix(normal, nonPerturbedNormal, smoothstep(uDosel.x, uDosel.y, length(vViewPosition))));`);
    };

    const terreno = new THREE.Mesh(geometria, materialSuelo);
    terreno.name = 'terreno';
    terreno.receiveShadow = sombras;
    grupo.add(terreno);

    // Suelo lejano: un marco de 700 × 700 m con un hueco donde está el terreno de Blender.
    {
        const forma = new THREE.Shape();
        forma.moveTo(-350, -350);
        forma.lineTo(350, -350);
        forma.lineTo(350, 350);
        forma.lineTo(-350, 350);
        const hueco = new THREE.Path();
        hueco.moveTo(AREA.x0, -AREA.z0);
        hueco.lineTo(AREA.x0, AREA.z0);
        hueco.lineTo(-AREA.x0, AREA.z0);
        hueco.lineTo(-AREA.x0, -AREA.z0);
        forma.holes.push(hueco);
        const geometriaLejana = new THREE.ShapeGeometry(forma);
        geometriaLejana.rotateX(-Math.PI / 2);
        const uv = geometriaLejana.attributes.uv;
        for (let i = 0; i < uv.count; i++) {
            // La forma deja el UV en metros; las texturas de tierra se repiten cada 4 m.
            uv.setXY(i, uv.getX(i) / 4, uv.getY(i) / 4);
        }
        const lejano = new THREE.Mesh(geometriaLejana, materialSuelo);
        lejano.name = 'terreno_lejano';
        grupo.add(lejano);
    }

    // ───────────── Plantas de soya ─────────────
    const variantes = [];
    const cantidadVariantes = movil ? 3 : 6;
    let materialTallo = null;
    let materialHoja = null;
    for (let n = 0; n < cantidadVariantes; n++) {
        const nombre = `soya_v6_var${n}`;
        const lod0 = recursos.soya.scene.getObjectByName(nombre);
        const lod1 = recursos.soya.scene.getObjectByName(`${nombre}_lod1`);
        if (!lod0 || !lod1) {
            continue;
        }
        variantes.push({ lod0: lod0.children, lod1: lod1.children });
        materialTallo ??= lod1.children[0].material;
        materialHoja ??= lod1.children[1].material;
    }
    if (variantes.length === 0) {
        throw new Error('soya.glb no trae las variantes esperadas');
    }
    // Hoja mate: con brillo, el sol bajo la llena de puntos blancos al moverse la cámara.
    materialHoja.roughness = 0.85;
    materialHoja.metalness = 0;
    const gris = 'vAltura';
    // Oscurece el pie de la planta (oclusión falsa) y, en la hoja, mezcla sana y estresada según la máscara.
    materialTallo.onBeforeCompile = (shader) => {
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', `#include <common>\nvarying float ${gris};`)
            .replace('#include <begin_vertex>', `#include <begin_vertex>\n${gris} = position.y;`);
        shader.fragmentShader = shader.fragmentShader
            .replace('#include <common>', `#include <common>\nvarying float ${gris};`)
            .replace('#include <map_fragment>', `#include <map_fragment>\ndiffuseColor.rgb *= mix(0.5, 1.0, smoothstep(0.0, 0.2, ${gris}));`);
    };
    materialHoja.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, uniformes);
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', `#include <common>
                varying float ${gris};
                varying float vProtegido;
                uniform sampler2D uMascara;
                uniform vec4 uArea;`)
            .replace('#include <begin_vertex>', `#include <begin_vertex>
                ${gris} = position.y;
                vProtegido = texture2D(uMascara, (instanceMatrix[3].xz - uArea.xy) / uArea.zw).r;`);
        shader.fragmentShader = shader.fragmentShader
            .replace('#include <common>', `#include <common>
                varying float ${gris};
                varying float vProtegido;
                uniform sampler2D uMapaEstres;`)
            .replace('#include <map_fragment>', `#include <map_fragment>
                vec3 estresada = texture2D(uMapaEstres, vMapUv).rgb;
                diffuseColor.rgb = mix(estresada, diffuseColor.rgb, smoothstep(0.2, 0.8, vProtegido));
                diffuseColor.rgb *= mix(0.5, 1.0, smoothstep(0.0, 0.2, ${gris}));`);
    };

    const calidad = {
        radio0: movil ? 0 : 2.6,
        radio1: movil ? 9 : 10,
        radioFoco: movil ? 6 : 8,
        pasoPlanta: movil ? 0.32 : 0.22,
    };
    const capacidad1 = Math.ceil((Math.PI * 10 * 10 * (1 / (PASO_FILA * 0.22))) / Math.max(1, variantes.length) * 0.7);
    const capacidad0 = Math.ceil(capacidad1 * 0.18);
    const instancias = variantes.map((variante) => {
        const crear = (partes, capacidad) =>
            partes.map((parte) => {
                const malla = new THREE.InstancedMesh(parte.geometry, parte.material, capacidad);
                malla.count = 0;
                malla.frustumCulled = false;
                malla.receiveShadow = sombras;
                grupo.add(malla);
                return malla;
            });
        return { lod0: crear(variante.lod0, capacidad0), lod1: crear(variante.lod1, capacidad1) };
    });

    let refrescos = 0;
    const camaraAnterior = new THREE.Vector3(1e9, 0, 0);
    const direccionAnterior = new THREE.Vector3();
    const focoAnterior = new THREE.Vector3(1e9, 0, 0);
    const direccion = new THREE.Vector3();
    let forzar = true;

    /** Coloca las plantas que se ven desde la cámara. Se llama cada cuadro; solo recalcula si la cámara se movió o giró. */
    function actualizar(camara, foco) {
        camara.getWorldDirection(direccion);
        if (
            !forzar &&
            camara.position.distanceToSquared(camaraAnterior) < 0.36 &&
            foco.distanceToSquared(focoAnterior) < 0.36 &&
            direccion.dot(direccionAnterior) > 0.9976
        ) {
            return;
        }
        forzar = false;
        camaraAnterior.copy(camara.position);
        focoAnterior.copy(foco);
        direccionAnterior.copy(direccion);
        refrescos++;

        const cuentas0 = instancias.map(() => 0);
        const cuentas1 = instancias.map(() => 0);
        const radio1 = calidad.radio1;
        const radio0 = calidad.radio0;
        const radioFoco = calidad.radioFoco;
        const alturaCamara = camara.position.y - altura(camara.position.x, camara.position.z);
        if (instancias.length > 0) {
            const tanV = Math.tan(THREE.MathUtils.degToRad(camara.fov) / 2);
            const tanH = tanV * camara.aspect;
            const cosMitad = Math.cos(Math.atan(Math.hypot(tanV, tanH)) + 0.18);
            // Desde las alturas del relato (cámara a decenas de metros) no hay plantas que dibujar.
            const alcance = alturaCamara < radio1 ? Math.sqrt(radio1 * radio1 - alturaCamara * alturaCamara) : 0;
            const sz = calidad.pasoPlanta;
            const minX = Math.min(camara.position.x - alcance, foco.x - radioFoco);
            const maxX = Math.max(camara.position.x + alcance, foco.x + radioFoco);
            const minZ = Math.min(camara.position.z - alcance, foco.z - radioFoco);
            const maxZ = Math.max(camara.position.z + alcance, foco.z + radioFoco);
            const i0 = Math.floor(minX / PASO_FILA);
            const i1 = Math.ceil(maxX / PASO_FILA);
            const j0 = Math.floor(minZ / sz);
            const j1 = Math.ceil(maxZ / sz);
            const cx = camara.position.x;
            const cy = camara.position.y;
            const cz = camara.position.z;
            for (let i = i0; i <= i1; i++) {
                for (let j = j0; j <= j1; j++) {
                    const x = i * PASO_FILA + (azar(i, j, 1) - 0.5) * 0.12;
                    const z = j * sz + (azar(i, j, 2) - 0.5) * sz * 0.6;
                    if (x < AREA.x0 + 2 || x > -AREA.x0 - 2 || z < AREA.z0 + 2 || z > -AREA.z0 - 2) {
                        continue;
                    }
                    const y = altura(x, z);
                    const dx = x - cx;
                    const dy = y - cy;
                    const dz = z - cz;
                    const d2 = dx * dx + dy * dy + dz * dz;
                    const f2 = (x - foco.x) ** 2 + (z - foco.z) ** 2;
                    if (d2 > radio1 * radio1 && f2 > radioFoco * radioFoco) {
                        continue;
                    }
                    if (d2 > 6 && (dx * direccion.x + dy * direccion.y + dz * direccion.z) / Math.sqrt(d2) < cosMitad) {
                        continue;
                    }
                    const v = Math.floor(azar(i, j, 3) * instancias.length);
                    const cerca = d2 < radio0 * radio0;
                    const cuentas = cerca ? cuentas0 : cuentas1;
                    const conjunto = cerca ? instancias[v].lod0 : instancias[v].lod1;
                    const indice = cuentas[v];
                    if (indice >= conjunto[0].instanceMatrix.count) {
                        continue;
                    }
                    cuentas[v]++;
                    const angulo = azar(i, j, 4) * Math.PI * 2;
                    // Las plantas del borde del alcance «crecen» desde pequeñas: sin corte seco contra el dosel.
                    const borde = Math.min(Math.sqrt(d2) / radio1, Math.sqrt(f2) / radioFoco);
                    const s = ESCALA_PLANTA * (0.8 + azar(i, j, 5) * 0.5) * (0.25 + 0.75 * (1 - suave(0.6, 1, borde)));
                    const alto = s * (0.9 + azar(i, j, 6) * 0.25);
                    const c = Math.cos(angulo) * s;
                    const sn = Math.sin(angulo) * s;
                    for (const malla of conjunto) {
                        malla.instanceMatrix.array.set([c, 0, -sn, 0, 0, alto, 0, 0, sn, 0, c, 0, x, y, z, 1], indice * 16);
                    }
                }
            }
        }
        instancias.forEach((conjunto, v) => {
            for (const malla of conjunto.lod0) {
                malla.count = cuentas0[v];
                malla.instanceMatrix.needsUpdate = true;
            }
            for (const malla of conjunto.lod1) {
                malla.count = cuentas1[v];
                malla.instanceMatrix.needsUpdate = true;
            }
        });
    }

    // ───────────── Estado del cultivo ─────────────
    /** Marca como protegido el cultivo bajo el dron (disco de `radio` m con borde suave). */
    function pintar(x, z, radio) {
        const c0 = Math.max(0, Math.floor((x - radio - AREA.x0) / CELDA));
        const c1 = Math.min(columnasMascara - 1, Math.ceil((x + radio - AREA.x0) / CELDA));
        const f0 = Math.max(0, Math.floor((z - radio - AREA.z0) / CELDA));
        const f1 = Math.min(filasMascara - 1, Math.ceil((z + radio - AREA.z0) / CELDA));
        let cambio = false;
        for (let f = f0; f <= f1; f++) {
            for (let c = c0; c <= c1; c++) {
                const d = Math.hypot(AREA.x0 + (c + 0.5) * CELDA - x, AREA.z0 + (f + 0.5) * CELDA - z);
                const valor = Math.round(255 * (1 - suave(radio * 0.6, radio, d)));
                const i = f * columnasMascara + c;
                if (valor > datosMascara[i]) {
                    datosMascara[i] = valor;
                    cambio = true;
                }
            }
        }
        if (cambio) {
            mascara.needsUpdate = true;
            hayPintado = true;
        }
    }

    function limpiar() {
        if (hayPintado) {
            datosMascara.fill(0);
            mascara.needsUpdate = true;
            hayPintado = false;
        }
    }

    /**
     * Baja el detalle cuando el equipo no da los cuadros: 1 quita el modelo
     * completo de las plantas; 2 además acorta el alcance.
     */
    function bajarDetalle(nivel) {
        if (nivel >= 1) {
            calidad.radio0 = 0;
        }
        if (nivel >= 2) {
            calidad.radio1 = movil ? 5 : 6.5;
            calidad.radioFoco = movil ? 3.5 : 5;
            calidad.pasoPlanta = movil ? 0.4 : 0.3;
        }
        forzar = true;
    }

    function liberar() {
        mascara.dispose();
        recursos.estres.dispose();
    }

    return { grupo, altura, actualizar, pintar, limpiar, bajarDetalle, liberar, refrescos: () => refrescos };
}
