/**
 * organisms/mapa-punto.js — mapa satelital (Leaflet + Esri) de solo lectura:
 * el punto de un terreno y, si trae geometría, su polígono. No edita nada.
 *
 * Cargado por `import()` dinámico desde app.js, solo cuando la página tiene un
 * `[data-ag-mapa-punto]`.
 */

import 'leaflet/dist/leaflet.css';
import L from 'leaflet';
import iconoMarcadorUrl from 'leaflet/dist/images/marker-icon.png';
import iconoMarcador2xUrl from 'leaflet/dist/images/marker-icon-2x.png';
import sombraMarcadorUrl from 'leaflet/dist/images/marker-shadow.png';

const ICONO_MARCADOR = L.icon({
    iconUrl: iconoMarcadorUrl,
    iconRetinaUrl: iconoMarcador2xUrl,
    shadowUrl: sombraMarcadorUrl,
    iconSize: [25, 41],
    iconAnchor: [12, 41],
    shadowSize: [41, 41],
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
    L.marker([lat, lng], { icon: ICONO_MARCADOR }).addTo(mapa);

    const geometria = leerGeometria(lienzo.dataset.geometria);

    if (geometria && (geometria.type === 'Polygon' || geometria.type === 'MultiPolygon')) {
        try {
            const capa = L.geoJSON(geometria, { style: { weight: 2, fillOpacity: 0.15 } }).addTo(mapa);
            mapa.fitBounds(capa.getBounds(), { padding: [24, 24], maxZoom: 17 });
        } catch {
            // Geometría malformada: queda el punto.
        }
    }

    requestAnimationFrame(() => mapa.invalidateSize());
}

document.querySelectorAll('[data-ag-mapa-punto]').forEach(inicializar);
