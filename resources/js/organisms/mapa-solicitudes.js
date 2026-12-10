/**
 * organisms/mapa-solicitudes.js — mapa del panel con las solicitudes publicadas (ADR 0069). Leaflet + tiles Esri +
 * leaflet.markercluster. Los puntos vienen de `GET /panel/mapa/datos` (GeoJSON); el color del marcador es el del grupo
 * de estado. Los filtros viven en el panel lateral y «Buscar en esta área» aplica el área visible como `bbox`.
 *
 * Todo texto llega del Blade por `data-textos` (el JS no traduce). Cargado por `import()` dinámico desde app.js, solo
 * cuando la página tiene un `[data-ag-mapa-solicitudes]`.
 */

import 'leaflet/dist/leaflet.css';
import L from 'leaflet';
import { MarkerClusterGroup } from 'leaflet.markercluster';

const CENTRO_POR_DEFECTO = [-17.783327, -63.18214];
const ZOOM_POR_DEFECTO = 6;
const ZOOM_MAXIMO_AL_AJUSTAR = 13;
const ATRIBUCION = 'Tiles &copy; Esri — Source: Esri, Maxar, Earthstar Geographics';
const URL_SATELITE = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';
const ESPERA_FILTROS_MS = 250;

function elemento(etiqueta, clase, texto) {
    const nodo = document.createElement(etiqueta);
    if (clase) {
        nodo.className = clase;
    }
    if (texto !== undefined && texto !== null) {
        nodo.textContent = texto;
    }

    return nodo;
}

function enlace(texto, href, externo) {
    const a = elemento('a', null, texto);
    a.href = href;
    if (externo) {
        a.target = '_blank';
        a.rel = 'noopener';
    }

    return a;
}

/** El contenido de la ventana de un marcador, armado con nodos (nada de HTML en texto). */
function construirPopup(p, textos) {
    const caja = elemento('div', 'ag-mapa-popup');
    caja.appendChild(elemento('h3', 'ag-mapa-popup__titulo', p.titulo));

    const ubicacion = [p.municipio, p.provincia, p.departamento].filter(Boolean).join(', ');
    const filas = [
        [textos.popup_cliente, p.cliente],
        [textos.popup_ubicacion, ubicacion || '—'],
        [textos.popup_estado, p.estado],
        [textos.popup_hectareas, `${p.hectareas} ha`],
        [textos.popup_fecha, p.fecha ?? '—'],
    ];
    const lista = elemento('dl', 'ag-mapa-popup__lista');
    filas.forEach(([etiqueta, valor]) => {
        lista.appendChild(elemento('dt', null, etiqueta));
        lista.appendChild(elemento('dd', null, valor));
    });
    caja.appendChild(lista);

    const enlaces = elemento('div', 'ag-mapa-popup__enlaces');
    enlaces.appendChild(enlace(textos.popup_ver_solicitud, p.url, false));
    enlaces.appendChild(enlace(textos.popup_google_maps, p.google_maps, true));
    caja.appendChild(enlaces);

    return caja;
}

function iconoDeGrupo(grupo) {
    return L.divIcon({
        className: `ag-mapa-pin ag-mapa-pin--${grupo ?? 'solicitudes'}`,
        iconSize: [20, 20],
        iconAnchor: [10, 10],
        popupAnchor: [0, -10],
    });
}

function iconoDeCluster(cluster) {
    return L.divIcon({
        html: `<span>${cluster.getChildCount()}</span>`,
        className: 'ag-mapa-cluster',
        iconSize: [36, 36],
    });
}

function inicializar(raiz) {
    if (raiz.dataset.agMapaListo === '1') {
        return;
    }

    const lienzo = raiz.querySelector('[data-ag-mapa-lienzo]');
    const formulario = raiz.querySelector('[data-ag-mapa-filtros]');
    if (!lienzo || !formulario) {
        return;
    }
    raiz.dataset.agMapaListo = '1';

    const textos = JSON.parse(raiz.dataset.textos || '{}');
    const catalogo = JSON.parse(raiz.dataset.catalogo || '[]');
    const urlDatos = raiz.dataset.urlDatos;
    const estado = raiz.querySelector('[data-ag-mapa-estado]');
    const aviso = raiz.querySelector('[data-ag-mapa-aviso]');
    const botonBuscarArea = raiz.querySelector('[data-ag-mapa-buscar-area]');
    const botonQuitarArea = raiz.querySelector('[data-ag-mapa-quitar-area]');
    const botonLimpiar = raiz.querySelector('[data-ag-mapa-limpiar]');
    const selectDepartamento = formulario.elements.departamento_codigo;
    const selectProvincia = formulario.elements.provincia_codigo;

    const mapa = L.map(lienzo, { zoomControl: false }).setView(CENTRO_POR_DEFECTO, ZOOM_POR_DEFECTO);
    L.control.zoom({ position: 'bottomright' }).addTo(mapa);
    L.tileLayer(URL_SATELITE, { attribution: ATRIBUCION, maxZoom: 19 }).addTo(mapa);

    const capa = new MarkerClusterGroup({ iconCreateFunction: iconoDeCluster, showCoverageOnHover: false, maxClusterRadius: 50 });
    mapa.addLayer(capa);

    let bbox = null;
    let peticion = null;
    let temporizador = null;

    const pintarEstado = (texto) => {
        estado.textContent = texto;
    };

    const textoCantidad = (cantidad) => {
        if (cantidad === 0) {
            return textos.cantidad_cero;
        }

        return cantidad === 1 ? textos.cantidad_una : textos.cantidad_varias.replace(':cantidad', cantidad);
    };

    const actualizarBotonesDeArea = () => {
        botonQuitarArea.hidden = bbox === null;
        botonQuitarArea.title = bbox === null ? '' : textos.area_activa;
    };

    /** Departamento → provincias: las opciones del select dependiente salen del catálogo. */
    const llenarProvincias = () => {
        const departamento = catalogo.find((d) => d.codigo === selectDepartamento.value);
        const anterior = selectProvincia.value;
        const provincias = departamento ? departamento.provincias : catalogo.flatMap((d) => d.provincias);

        selectProvincia.replaceChildren();
        const todas = document.createElement('option');
        todas.value = '';
        todas.textContent = textos.filtro_todas;
        selectProvincia.appendChild(todas);
        provincias
            .slice()
            .sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'))
            .forEach((provincia) => {
                const opcion = document.createElement('option');
                opcion.value = provincia.codigo;
                opcion.textContent = provincia.nombre;
                selectProvincia.appendChild(opcion);
            });

        selectProvincia.value = provincias.some((p) => p.codigo === anterior) ? anterior : '';
        selectProvincia.dispatchEvent(new Event('change', { bubbles: false }));
    };

    const parametros = () => {
        const datos = new URLSearchParams();
        formulario.querySelectorAll('input[name="grupos[]"]:checked').forEach((marca) => datos.append('grupos[]', marca.value));
        ['departamento_codigo', 'provincia_codigo', 'municipio', 'desde', 'hasta'].forEach((campo) => {
            const valor = formulario.elements[campo]?.value ?? '';
            if (valor !== '') {
                datos.set(campo, valor);
            }
        });
        if (bbox !== null) {
            datos.set('bbox', bbox);
        }

        return datos;
    };

    const cargar = async ({ ajustar }) => {
        const datos = parametros();
        peticion?.abort();

        // Sin ningún estado encendido no hay nada que pedir: se vacía el mapa.
        if (!datos.has('grupos[]')) {
            capa.clearLayers();
            aviso.hidden = true;
            pintarEstado(textoCantidad(0));

            return;
        }

        const control = new AbortController();
        peticion = control;
        pintarEstado(textos.cargando);

        try {
            const respuesta = await fetch(`${urlDatos}?${datos.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: control.signal,
            });
            if (!respuesta.ok) {
                throw new Error(String(respuesta.status));
            }
            const geojson = await respuesta.json();

            capa.clearLayers();
            const marcadores = geojson.features.map((rasgo) => {
                const [lng, lat] = rasgo.geometry.coordinates;
                const marcador = L.marker([lat, lng], { icon: iconoDeGrupo(rasgo.properties.grupo), title: rasgo.properties.titulo });
                marcador.bindPopup(() => construirPopup(rasgo.properties, textos), { maxWidth: 300 });

                return marcador;
            });
            capa.addLayers(marcadores);

            pintarEstado(textoCantidad(geojson.meta.cantidad));
            aviso.hidden = !geojson.meta.truncado;
            aviso.textContent = geojson.meta.truncado ? textos.truncado : '';

            if (ajustar && marcadores.length > 0) {
                mapa.fitBounds(capa.getBounds(), { padding: [32, 32], maxZoom: ZOOM_MAXIMO_AL_AJUSTAR });
            }
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            pintarEstado(textos.error_carga);
        }
    };

    const alCambiarFiltros = () => {
        window.clearTimeout(temporizador);
        temporizador = window.setTimeout(() => cargar({ ajustar: bbox === null }), ESPERA_FILTROS_MS);
    };

    selectDepartamento.addEventListener('change', llenarProvincias);
    formulario.addEventListener('change', alCambiarFiltros);
    formulario.addEventListener('submit', (evento) => evento.preventDefault());

    botonBuscarArea.addEventListener('click', () => {
        // west,south,east,north = minLng,minLat,maxLng,maxLat, el orden del bbox del endpoint.
        bbox = mapa.getBounds().toBBoxString();
        actualizarBotonesDeArea();
        cargar({ ajustar: false });
    });

    botonQuitarArea.addEventListener('click', () => {
        bbox = null;
        actualizarBotonesDeArea();
        cargar({ ajustar: true });
    });

    botonLimpiar.addEventListener('click', () => {
        formulario.querySelectorAll('input[name="grupos[]"]').forEach((marca) => {
            marca.checked = marca.defaultChecked;
        });
        ['departamento_codigo', 'provincia_codigo', 'municipio', 'desde', 'hasta'].forEach((campo) => {
            const control = formulario.elements[campo];
            if (control) {
                control.value = '';
                control.dispatchEvent(new Event('change', { bubbles: false }));
            }
        });
        llenarProvincias();
        bbox = null;
        actualizarBotonesDeArea();
        cargar({ ajustar: true });
    });

    llenarProvincias();
    actualizarBotonesDeArea();
    cargar({ ajustar: true });
    requestAnimationFrame(() => mapa.invalidateSize());
}

document.querySelectorAll('[data-ag-mapa-solicitudes]').forEach(inicializar);
