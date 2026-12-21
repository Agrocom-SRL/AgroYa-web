/**
 * organisms/mapa-punto.js — mapa satelital (Leaflet + Esri) de solo lectura:
 * el punto de un terreno y, si trae geometría, su polígono. No edita nada.
 *
 * El pin es un SVG en `currentColor` y el polígono lleva una clase: los dos
 * toman el color de los tokens (`--ag-color-danger`, `--ag-color-info`) desde
 * resources/css/components/mapa-punto.css, sin un solo hex en este archivo.
 *
 * Cargado por `import()` dinámico desde app.js, solo cuando la página tiene un
 * `[data-ag-mapa-punto]`.
 */

import 'leaflet/dist/leaflet.css';
import L from 'leaflet';

// Pin «location_on» de Material Symbols: la punta queda en el punto exacto.
const PIN_SVG = '<svg viewBox="0 0 24 24" width="36" height="36" aria-hidden="true" focusable="false">'
    + '<path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5z"/>'
    + '</svg>';

const ICONO_MARCADOR = L.divIcon({
    html: PIN_SVG,
    className: 'ag-mapa-punto__pin',
    iconSize: [36, 36],
    iconAnchor: [18, 34],
});

const ZOOM_CON_PUNTO = 15;
const ATRIBUCION = 'Tiles &copy; Esri — Source: Esri, Maxar, Earthstar Geographics';
const URL_SATELITE = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';

function leerGeometria(texto) {
    if (!texto) {
        return null;
    }

    try {
        return JSON.parse(texto);
    } catch {
        return null;
    }
}

function inicializar(lienzo) {
    if (lienzo.dataset.agMapaListo === '1') {
        return;
    }

    const lat = Number.parseFloat(lienzo.dataset.lat);
    const lng = Number.parseFloat(lienzo.dataset.lng);

    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
        return;
    }

    lienzo.dataset.agMapaListo = '1';

    const mapa = L.map(lienzo, { zoomControl: false }).setView([lat, lng], ZOOM_CON_PUNTO);
    L.control.zoom({ position: 'bottomright' }).addTo(mapa);
    L.tileLayer(URL_SATELITE, { attribution: ATRIBUCION, maxZoom: 19 }).addTo(mapa);
    L.marker([lat, lng], { icon: ICONO_MARCADOR, keyboard: false }).addTo(mapa);

    const geometria = leerGeometria(lienzo.dataset.geometria);

    if (geometria && (geometria.type === 'Polygon' || geometria.type === 'MultiPolygon')) {
        try {
            const capa = L.geoJSON(geometria, { style: { className: 'ag-mapa-punto__poligono', weight: 2, fillOpacity: 0.15 } }).addTo(mapa);
            mapa.fitBounds(capa.getBounds(), { padding: [24, 24], maxZoom: 17 });
        } catch {
            // Geometría malformada: queda el punto.
        }
    }

    requestAnimationFrame(() => mapa.invalidateSize());
}

document.querySelectorAll('[data-ag-mapa-punto]').forEach(inicializar);
