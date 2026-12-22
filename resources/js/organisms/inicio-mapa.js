/**
 * organisms/inicio-mapa.js — mapa general de Inicio › Mapas (ADR 0080). Google Maps (mapTypeId 'hybrid') cuando hay
 * llave en Configuración › Mapas; Leaflet + Esri (imágenes + etiquetas) como respaldo sin llave. Dibuja las solicitudes
 * (píldora con UN relleno, el del estado) y las propiedades (pin del color del cliente) que vienen de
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

/** Píldora de solicitud: «Bs 121» o, sin precio, cultivo y hectáreas. Un solo color: el del estado. Con borde/anillo si es urgente. */
function crearPildora(p) {
    const clases = [`ag-mapa-pildora`, `ag-mapa-tono--${TONO.test(p.tono) ? p.tono : 'info'}`];
    if (p.urgente) {
        clases.push('ag-inicio-mapa__pildora--urgente');
    }
    const nodo = el('div', clases.join(' '));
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

function icono(nombre) {
    const nodo = el('span', 'ag-icon', nombre);
    nodo.setAttribute('aria-hidden', 'true');

    return nodo;
}

function fila(lista, etiqueta, valor, urgente = false) {
    if (valor === null || valor === undefined || valor === '') {
        return;
    }
    const item = el('div', 'ag-mapa-popup__dato');
    item.appendChild(el('dt', null, etiqueta));
    item.appendChild(el('dd', urgente ? 'ag-mapa-popup__valor--urgente' : null, String(valor)));
    lista.appendChild(item);
}

/** Card del popup (patrones del panel): título con badge de estado, cliente, datos en dos columnas y acciones. */
function crearPopup(p, t, cerrar) {
    const caja = el('div', 'ag-mapa-popup');
    const esSolicitud = p.tipo === 'solicitud';

    const cabecera = el('div', 'ag-mapa-popup__cabecera');
    const titulo = el('h3', 'ag-mapa-popup__titulo', esSolicitud ? p.cultivo ?? t.popup_propiedad_titulo : p.propiedad);
    cabecera.appendChild(titulo);
    if (esSolicitud) {
        const badges = el('div', 'ag-mapa-popup__badges');
        badges.appendChild(el('span', `ag-badge ag-mapa-tono--${TONO.test(p.tono) ? p.tono : 'info'} ag-mapa-popup__estado`, p.estado));
        if (p.urgente) {
            badges.appendChild(el('span', 'ag-badge ag-mapa-popup__urgente', t.popup_urgente));
        }
        cabecera.appendChild(badges);
    }
    caja.appendChild(cabecera);
    caja.appendChild(el('p', 'ag-mapa-popup__cliente', p.cliente));

    const lista = el('dl', 'ag-mapa-popup__lista');
    if (esSolicitud) {
        fila(lista, t.popup_hectareas, `${p.hectareas} ha`);
        fila(lista, t.popup_precio_total, p.monto);
        fila(lista, t.popup_precio_ha, p.precio_ha);
        fila(lista, t.popup_propiedad, p.propiedad);
        fila(lista, t.popup_ubicacion, p.ubicacion);
        fila(lista, t.popup_fecha_limite, p.fecha_limite, p.fecha_limite_urgente === true);
    } else {
        fila(lista, t.popup_ubicacion, p.ubicacion);
        fila(lista, t.popup_hectareas, p.hectareas === null ? null : `${p.hectareas} ha`);
        fila(lista, t.popup_solicitudes, p.solicitudes);
    }
    caja.appendChild(lista);

    const acciones = el('div', 'ag-mapa-popup__acciones');
    const enlace = el('a', 'ag-button ag-button--primary ag-button--sm', esSolicitud ? t.popup_ver_solicitud : t.popup_ver_cliente);
    enlace.href = p.url;
    acciones.appendChild(enlace);
    const botonCerrar = el('button', 'ag-button ag-button--outline ag-button--sm', t.popup_cerrar);
    botonCerrar.type = 'button';
    botonCerrar.addEventListener('click', cerrar);
    acciones.appendChild(botonCerrar);
    caja.appendChild(acciones);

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

/** Adaptador de Google Maps: marcadores y popup HTML con OverlayView (sin el InfoWindow por defecto). */
function adaptadorGoogle(lienzo) {
    const g = window.google.maps;
    const mapa = new g.Map(lienzo, {
        center: CENTRO,
        zoom: ZOOM,
        mapTypeId: 'hybrid',
        disableDefaultUI: true,
        zoomControl: false,
        mapTypeControl: false,
        fullscreenControl: false,
        streetViewControl: false,
        rotateControl: false,
        scaleControl: false,
        gestureHandling: 'greedy',
        clickableIcons: false,
    });

    class CapaHtml extends g.OverlayView {
        constructor(posicion, contenido, ancla) {
            super();
            this.posicion = new g.LatLng(posicion.lat, posicion.lng);
            this.contenido = contenido;
            this.ancla = ancla;
            contenido.style.position = 'absolute';
        }

        onAdd() {
            this.getPanes().overlayMouseTarget.appendChild(this.contenido);
            g.OverlayView.preventMapHitsAndGesturesFrom(this.contenido);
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
    let abierto = null;
    const cerrar = () => {
        abierto?.setMap(null);
        abierto = null;
    };
    mapa.addListener('click', cerrar);

    return {
        agregar(posicion, contenido, popup) {
            const marcador = new CapaHtml(posicion, contenido);
            contenido.addEventListener('click', (e) => {
                e.stopPropagation();
                cerrar();
                const tarjeta = el('div', 'ag-mapa-popup-ancla');
                tarjeta.appendChild(popup(cerrar));
                abierto = new CapaHtml(posicion, tarjeta);
                abierto.setMap(mapa);
            });
            marcador.setMap(mapa);
            marcadores.push(marcador);

            return contenido;
        },
        limpiar() {
            marcadores.splice(0).forEach((m) => m.setMap(null));
            cerrar();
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
    const mapa = L.map(lienzo, { zoomControl: false, attributionControl: true }).setView([CENTRO.lat, CENTRO.lng], ZOOM);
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
            L.marker([posicion.lat, posicion.lng], { icon: icono })
                .bindPopup(() => popup(() => mapa.closePopup()), { maxWidth: 320, minWidth: 260, closeButton: false, className: 'ag-mapa-popup-leaflet' })
                .addTo(capa);

            return contenido;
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
    const etiquetar = (boton, texto) => {
        boton.setAttribute('aria-label', texto);
        boton.title = texto;
    };
    etiquetar(botonVista, t.vista_mapa);
    botonVista.addEventListener('click', () => {
        satelite = !satelite;
        adaptador.vista(satelite);
        etiquetar(botonVista, satelite ? t.vista_mapa : t.vista_satelite);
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
        const activa = document.fullscreenElement !== null;
        etiquetar(botonPantalla, activa ? t.salir_pantalla_completa : t.pantalla_completa);
        botonPantalla.querySelector('.ag-icon').textContent = activa ? 'fullscreen_exit' : 'fullscreen';
        window.setTimeout(() => adaptador.redimensionar(), 100);
    });

    // Filtros (solo del cliente): ocultan o muestran marcadores sin volver a pedir los datos.
    const porEstado = new Map();
    const contadores = new Map();
    raiz.querySelectorAll('[data-ag-mapa-filtro]').forEach((boton) => {
        const clave = boton.dataset.agMapaFiltro;
        const alternar = () => {
            const activo = boton.getAttribute('aria-pressed') !== 'true';
            boton.setAttribute('aria-pressed', String(activo));
            const nodos = porEstado.get(clave) ?? [];
            nodos.forEach((nodo) => nodo.classList.toggle('ag-mapa--oculto', !activo));
        };
        boton.addEventListener('click', alternar);
        contadores.set(clave, boton.querySelector('[data-ag-mapa-cantidad]'));
    });
    const panelFiltros = raiz.querySelector('[data-ag-mapa-filtros]');
    const plegar = raiz.querySelector('[data-ag-mapa-plegar]');
    plegar?.addEventListener('click', () => {
        const plegado = panelFiltros.classList.toggle('ag-inicio-mapa__filtros--plegado');
        plegar.setAttribute('aria-expanded', String(!plegado));
        plegar.querySelector('.ag-icon').textContent = plegado ? 'expand_less' : 'expand_more';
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
        const cuentas = new Map();
        const grupos = new Map();

        // Propiedades primero: las píldoras de solicitud quedan encima del pin de su propiedad.
        const orden = [...datos.features].sort((a, b) => (a.properties.tipo === 'propiedad' ? -1 : 1) - (b.properties.tipo === 'propiedad' ? -1 : 1));
        orden.forEach((rasgo) => {
            const [lng, lat] = rasgo.geometry.coordinates;
            const p = rasgo.properties;
            const posicion = { lat, lng };
            posiciones.push(posicion);
            const contenido = p.tipo === 'solicitud' ? crearPildora(p) : crearPin(p);

            // Coordenadas idénticas: las píldoras se reparten en un círculo (en píxeles) alrededor del punto.
            const clave = `${lat.toFixed(5)},${lng.toFixed(5)}`;
            const n = grupos.get(clave) ?? 0;
            grupos.set(clave, n + 1);
            if (n > 0) {
                const angulo = n * 2.4;
                const radio = 22 + 8 * Math.floor(n / 6);
                contenido.style.setProperty('--ag-mapa-dx', `${Math.round(Math.cos(angulo) * radio * 2)}px`);
                contenido.style.setProperty('--ag-mapa-dy', `${Math.round(Math.sin(angulo) * radio)}px`);
            }

            adaptador.agregar(posicion, contenido, (cerrar) => crearPopup(p, t, cerrar));
            if (p.tipo === 'solicitud') {
                const lista = porEstado.get(p.estado_codigo) ?? [];
                lista.push(contenido);
                porEstado.set(p.estado_codigo, lista);
                cuentas.set(p.estado_codigo, (cuentas.get(p.estado_codigo) ?? 0) + 1);
            }
        });
        contadores.forEach((nodo, clave) => {
            nodo.textContent = String(cuentas.get(clave) ?? 0);
        });

        estado.textContent = datos.meta.truncado ? t.truncado : '';
        estado.hidden = !datos.meta.truncado;
        adaptador.ajustar(posiciones);
    } catch (error) {
        estado.textContent = t.error_carga;
    }
}

document.querySelectorAll('[data-ag-inicio-mapa]').forEach(inicializar);
