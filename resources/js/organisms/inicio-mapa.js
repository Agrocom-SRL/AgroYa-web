/**
 * organisms/inicio-mapa.js — mapa general de Inicio › Mapas (ADR 0080). Google Maps (mapTypeId 'hybrid') cuando hay
 * llave en Configuración › Mapas; Leaflet + Esri (imágenes + etiquetas) como respaldo sin llave. Dibuja las solicitudes
 * (píldora con relleno por estado y anillo del cliente) y las propiedades (pin del color del cliente) que vienen de
 * `GET /panel/inicio/mapa/datos`. Todo texto llega por `data-textos` (el JS no traduce) y todo dato del usuario entra
 * al DOM con `textContent`.
 */

const CENTRO = { lat: -17.783327, lng: -63.18214 };
const ZOOM = 6;
const URL_IMAGENES = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';
const URL_ETIQUETAS = 'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}';
const URL_CALLES = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}';
const ATRIBUCION = 'Tiles &copy; Esri';
const HEX = /^#[0-9a-f]{6}$/i;
const TONO = /^[a-z0-9-]+$/;
const SVG_NS = 'http://www.w3.org/2000/svg';

function el(etiqueta, clase, texto) {
    const nodo = document.createElement(etiqueta);
    if (clase) {
        nodo.className = clase;
    }
    if (texto !== undefined && texto !== null) {
        nodo.textContent = texto;
    }

    return nodo;
}

function colorCliente(p) {
    return HEX.test(p.color_cliente ?? '') ? p.color_cliente : null;
}

/** Píldora de solicitud: «Bs 121» o, sin precio, cultivo y hectáreas. */
function crearPildora(p) {
    const nodo = el('div', `ag-mapa-pildora ag-mapa-tono--${TONO.test(p.tono) ? p.tono : 'info'}`);
    const color = colorCliente(p);
    if (color) {
        nodo.style.setProperty('--ag-mapa-cliente', color);
    }
    nodo.appendChild(el('span', 'ag-mapa-pildora__punto'));
    nodo.appendChild(el('span', null, p.monto ?? [p.cultivo, `${p.hectareas} ha`].filter(Boolean).join(' · ')));

    return nodo;
}

/** Pin de propiedad con una casa en SVG. */
function crearPin(p) {
    const nodo = el('div', 'ag-mapa-pin');
    const color = colorCliente(p);
    if (color) {
        nodo.style.setProperty('--ag-mapa-cliente', color);
    }
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    const ruta = document.createElementNS(SVG_NS, 'path');
    ruta.setAttribute('d', 'M12 3 2 12h3v8h5v-6h4v6h5v-8h3z');
    svg.appendChild(ruta);
    nodo.appendChild(svg);

    return nodo;
}

function fila(lista, etiqueta, valor) {
    if (valor === null || valor === undefined || valor === '') {
        return;
    }
    lista.appendChild(el('dt', null, etiqueta));
    lista.appendChild(el('dd', null, String(valor)));
}

function crearPopup(p, t) {
    const caja = el('div', 'ag-mapa-popup');
    const esSolicitud = p.tipo === 'solicitud';
    caja.appendChild(el('h3', 'ag-mapa-popup__titulo', esSolicitud ? p.cultivo ?? t.popup_propiedad_titulo : p.propiedad));

    if (esSolicitud) {
        const estado = el('span', `ag-mapa-popup__estado ag-mapa-tono--${TONO.test(p.tono) ? p.tono : 'info'}`, p.estado);
        caja.appendChild(estado);
    }

    const lista = el('dl', 'ag-mapa-popup__lista');
    if (esSolicitud) {
        fila(lista, t.popup_hectareas, `${p.hectareas} ha`);
        fila(lista, t.popup_precio, p.monto);
        fila(lista, t.popup_precio_ha, p.precio_ha);
        fila(lista, t.popup_cliente, p.cliente);
        fila(lista, t.popup_propiedad, p.propiedad);
        fila(lista, t.popup_ubicacion, p.ubicacion);
        fila(lista, t.popup_fecha_limite, p.fecha_limite);
    } else {
        fila(lista, t.popup_cliente, p.cliente);
        fila(lista, t.popup_ubicacion, p.ubicacion);
        fila(lista, t.popup_hectareas, p.hectareas === null ? null : `${p.hectareas} ha`);
        fila(lista, t.popup_solicitudes, p.solicitudes);
    }
    caja.appendChild(lista);

    const enlace = el('a', 'ag-mapa-popup__enlace', esSolicitud ? t.popup_ver_solicitud : t.popup_ver_cliente);
    enlace.href = p.url;
    caja.appendChild(enlace);

    return caja;
}

function cargarGoogle(llave) {
    if (window.google?.maps) {
        return Promise.resolve();
    }

    return new Promise((resolver, rechazar) => {
        window.__agInicioMapaListo = resolver;
        const script = document.createElement('script');
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(llave)}&v=weekly&callback=__agInicioMapaListo`;
        script.async = true;
        script.onerror = rechazar;
        document.head.appendChild(script);
    });
}

/** Adaptador de Google Maps: marcadores HTML con OverlayView y InfoWindow para el popup. */
function adaptadorGoogle(lienzo) {
    const g = window.google.maps;
    const mapa = new g.Map(lienzo, {
        center: CENTRO, zoom: ZOOM, mapTypeId: 'hybrid', disableDefaultUI: true, gestureHandling: 'greedy', clickableIcons: false,
    });
    const ventana = new g.InfoWindow();

    class MarcadorHtml extends g.OverlayView {
        constructor(posicion, contenido, alClic) {
            super();
            this.posicion = new g.LatLng(posicion.lat, posicion.lng);
            this.contenido = contenido;
            contenido.style.position = 'absolute';
            contenido.addEventListener('click', (e) => {
                e.stopPropagation();
                alClic();
            });
        }

        onAdd() {
            this.getPanes().overlayMouseTarget.appendChild(this.contenido);
        }

        draw() {
            const punto = this.getProjection().fromLatLngToDivPixel(this.posicion);
            this.contenido.style.left = `${punto.x}px`;
            this.contenido.style.top = `${punto.y}px`;
        }

        onRemove() {
            this.contenido.remove();
        }
    }

    const marcadores = [];

    return {
        agregar(posicion, contenido, popup) {
            const marcador = new MarcadorHtml(posicion, contenido, () => {
                ventana.setContent(popup());
                ventana.setPosition(posicion);
                ventana.open({ map: mapa });
            });
            marcador.setMap(mapa);
            marcadores.push(marcador);
        },
        limpiar() {
            marcadores.splice(0).forEach((m) => m.setMap(null));
            ventana.close();
        },
        zoom(delta) {
            mapa.setZoom((mapa.getZoom() ?? ZOOM) + delta);
        },
        vista(satelite) {
            mapa.setMapTypeId(satelite ? 'hybrid' : 'roadmap');
        },
        ajustar(posiciones) {
            if (posiciones.length === 0) {
                return;
            }
            const limites = new g.LatLngBounds();
            posiciones.forEach((p) => limites.extend(p));
            mapa.fitBounds(limites, 48);
        },
        redimensionar() {
            g.event.trigger(mapa, 'resize');
        },
    };
}

/** Adaptador de respaldo: Leaflet + Esri (imágenes con etiquetas, o calles). */
async function adaptadorLeaflet(lienzo) {
    await import('leaflet/dist/leaflet.css');
    const L = (await import('leaflet')).default;
    const mapa = L.map(lienzo, { zoomControl: false }).setView([CENTRO.lat, CENTRO.lng], ZOOM);
    const satelite = L.layerGroup([
        L.tileLayer(URL_IMAGENES, { attribution: ATRIBUCION, maxZoom: 19 }),
        L.tileLayer(URL_ETIQUETAS, { maxZoom: 19 }),
    ]);
    const calles = L.tileLayer(URL_CALLES, { attribution: ATRIBUCION, maxZoom: 19 });
    satelite.addTo(mapa);
    const capa = L.layerGroup().addTo(mapa);

    return {
        agregar(posicion, contenido, popup) {
            const icono = L.divIcon({ html: contenido, className: 'ag-mapa-marcador', iconSize: [0, 0] });
            L.marker([posicion.lat, posicion.lng], { icon: icono }).bindPopup(popup, { maxWidth: 300 }).addTo(capa);
        },
        limpiar() {
            capa.clearLayers();
        },
        zoom(delta) {
            mapa.setZoom(mapa.getZoom() + delta);
        },
        vista(esSatelite) {
            if (esSatelite) {
                mapa.removeLayer(calles);
                satelite.addTo(mapa);
            } else {
                mapa.removeLayer(satelite);
                calles.addTo(mapa);
            }
        },
        ajustar(posiciones) {
            if (posiciones.length > 0) {
                mapa.fitBounds(posiciones.map((p) => [p.lat, p.lng]), { padding: [48, 48], maxZoom: 14 });
            }
        },
        redimensionar() {
            mapa.invalidateSize();
        },
    };
}

async function inicializar(raiz) {
    if (raiz.dataset.agMapaListo === '1') {
        return;
    }
    raiz.dataset.agMapaListo = '1';

    const t = JSON.parse(raiz.dataset.textos || '{}');
    const lienzo = raiz.querySelector('[data-ag-mapa-lienzo]');
    const estado = raiz.querySelector('[data-ag-mapa-estado]');
    let adaptador;

    try {
        if (raiz.dataset.proveedor === 'google' && raiz.dataset.googleKey) {
            await cargarGoogle(raiz.dataset.googleKey);
            adaptador = adaptadorGoogle(lienzo);
        } else {
            adaptador = await adaptadorLeaflet(lienzo);
        }
    } catch (error) {
        estado.textContent = t.error_google;

        return;
    }

    let satelite = true;
    const botonVista = raiz.querySelector('[data-ag-mapa-vista]');
    botonVista.textContent = t.vista_mapa;
    botonVista.addEventListener('click', () => {
        satelite = !satelite;
        adaptador.vista(satelite);
        botonVista.textContent = satelite ? t.vista_mapa : t.vista_satelite;
        botonVista.title = botonVista.textContent;
    });
    raiz.querySelectorAll('[data-ag-mapa-zoom]').forEach((boton) => {
        boton.addEventListener('click', () => adaptador.zoom(Number(boton.dataset.agMapaZoom)));
    });
    const botonPantalla = raiz.querySelector('[data-ag-mapa-pantalla]');
    botonPantalla.addEventListener('click', () => {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else {
            raiz.requestFullscreen?.();
        }
    });
    document.addEventListener('fullscreenchange', () => {
        botonPantalla.textContent = document.fullscreenElement ? t.salir_pantalla_completa : t.pantalla_completa;
        window.setTimeout(() => adaptador.redimensionar(), 100);
    });

    try {
        const respuesta = await fetch(raiz.dataset.urlDatos, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!respuesta.ok) {
            throw new Error(String(respuesta.status));
        }
        const datos = await respuesta.json();
        const posiciones = [];

        // Propiedades primero: las píldoras de solicitud quedan encima del pin de su propiedad.
        const orden = [...datos.features].sort((a, b) => (a.properties.tipo === 'propiedad' ? -1 : 1) - (b.properties.tipo === 'propiedad' ? -1 : 1));
        orden.forEach((rasgo) => {
            const [lng, lat] = rasgo.geometry.coordinates;
            const p = rasgo.properties;
            const posicion = { lat, lng };
            posiciones.push(posicion);
            adaptador.agregar(posicion, p.tipo === 'solicitud' ? crearPildora(p) : crearPin(p), () => crearPopup(p, t));
        });

        estado.textContent = datos.meta.truncado ? t.truncado : '';
        estado.hidden = !datos.meta.truncado;
        adaptador.ajustar(posiciones);
    } catch (error) {
        estado.textContent = t.error_carga;
    }
}

document.querySelectorAll('[data-ag-inicio-mapa]').forEach(inicializar);
