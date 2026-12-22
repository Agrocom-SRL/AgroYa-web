# ADR 0080 — Inicio con Tablero y Mapas: mapa general de solicitudes y propiedades

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Sustituye a:** ADR 0069 (mapa de solicitudes en el panel) · **Enmienda:** ADR 0016 (llave de Google Maps visible) · **Relacionada con:** ADR 0063 (latitud y longitud de los terrenos), ADR 0003 (módulos)

## Contexto

El mapa de la 0069 vivía en Mercado › Solicitudes, mostraba solo solicitudes abiertas o en curso con una barra de filtros, y siempre dibujaba con Leaflet: nunca consultaba el proveedor de mapa, y en el entorno local `mapas.proveedor_preferido` estaba en `leaflet` y no había llave de Google. El dueño quiere un mapa general, a pantalla completa, que muestre también dónde están las propiedades de cada cliente.

## Decisión

1. **Inicio pasa a ser un módulo con dos ítems**: «Tablero» (`panel.dashboard`, permiso `seguridad.dashboard.ver`, la página de siempre) y «Mapas» (`panel.inicio.mapa.index`, `/panel/inicio/mapa`, permiso `solicitudes.solicitud.ver`). El seeder del menú es idempotente: quita la ruta y el permiso del antiguo acceso directo y da de baja (soft delete) la entrada «Mapa» de Mercado.
2. **Se elimina el mapa de la 0069** con todo lo suyo: la ruta `/panel/mapa` (sin redirección), su controlador, filtros, vista, JS, CSS, textos y pruebas. La única página de mapa es Inicio › Mapas, con su endpoint propio `GET /panel/inicio/mapa/datos` (GeoJSON, solo del panel, fuera de `/api` y del contrato OpenAPI) y **sin barra de filtros**.
3. **El mapa ocupa toda el área de contenido** bajo el header (`panel-layout` con `sinMargen`). Vista híbrida satelital por defecto, con zoom +/−, cambio híbrido/mapa y pantalla completa.
4. **Proveedor**: con llave de Google Maps (`mapas.google_maps_api_key`), Google Maps JS con `mapTypeId` `hybrid`; sin llave, Leaflet + Esri (imágenes más capa de etiquetas y límites) y un aviso con enlace a Configuración › Mapas. Se retira `mapas.proveedor_preferido` (la casilla «Usar siempre Leaflet»): una migración borra su fila y `ResolverProveedorMapa` aplica una sola regla. Quien no quiere Google no carga la llave.
5. **Enmienda a la 0016**: la llave de Google Maps es una llave de navegador que de todos modos viaja en el HTML del mapa, y el panel es solo del personal; por eso `es_secreto` pasa a `false` y el campo la muestra completa y editable. Se sigue guardando cifrada en reposo.
6. **Marcadores**. Solicitudes: todas las no borrador, como píldora (borde blanco, sombra, texto blanco en negrita; «Bs 1.210» o, sin monto, cultivo y hectáreas), con el relleno del estado y un anillo y un punto del color del cliente. Propiedades: un pin redondo con una casa por cada terreno con coordenadas, del color del cliente.
7. **Color del cliente**: `ColorDeCliente` (única fuente, con prueba) deriva el color del id con una paleta de 16 tonos sin verdes (salvo limas fluorescentes), sin naranjas, rojos ni vinos, para no confundirse con el estado. Son datos y no un tema, por eso son hexadecimales y no tokens.
8. **Popups** (card del panel, todo texto con `textContent`): solicitud con cultivo, superficie, precio, estado, cliente, propiedad, ubicación, fecha límite y enlace a su ficha; propiedad con nombre, cliente, ubicación, superficie, cantidad de solicitudes y enlace a la ficha del cliente (no hay ficha de propiedad).
9. **Datos**: `LecturaMapaDeSolicitudes` hace una consulta con join por tipo (sin N+1), solo con coordenadas, hasta 2000 puntos por tipo; `meta.truncado` avisa si hubo más.

## Estado de la solicitud → color

| Estado | Token |
|---|---|
| abierta (publicada) | `accent` (naranja) |
| con ofertas | `info` |
| adjudicada | `primary-2` |
| en ejecución | `distintivo-1` |
| en reclamo | `warning` |
| finalizada | `success` (verde) |
| calificada | `distintivo-2` |
| cancelada | `danger` (vino) |

La rescisión no es un estado de la solicitud (es un campo), así que no tiene color propio; el borrador no se muestra. No existe un token «alternative»: se usan los distintivos.

## Lo que se cuida

- El panel muestra el nombre del cliente: es personal con permiso de ver solicitudes, igual que en la ficha.
- Sin agrupación (cluster) por ahora: con mucha densidad las píldoras se superponen.

## Enmienda (2026-12-10): estilos, filtros y controles

Tras ver la página, el dueño pidió estos cambios, que reemplazan lo dicho arriba donde choca:

- **Solicitudes solo por estado**: la píldora lleva un único color de relleno, el del estado, con borde blanco y sombra, como en la app del operador. Se quitan el anillo, el borde y el punto del color del cliente.
- **Cliente solo en propiedades**: el color de `ColorDeCliente` vive únicamente en los pines de propiedades; el JSON de las solicitudes ya no trae `color_cliente`.
- **Filtros por estado**: la leyenda pasa a ser un panel plegable abajo a la izquierda, con un botón (`aria-pressed`) por estado con su color y su cantidad, y otro para las propiedades. Filtran solo en el navegador, sin pedir de nuevo los datos.
- **Controles flotantes**: acercar, alejar, cambiar vista y pantalla completa son botones circulares blancos con sombra (estilo Material FAB) abajo a la derecha; se desactivan los controles nativos de Google y de Leaflet.
- **Popup propio**: una card del panel (título con badge de estado, cliente, datos en dos columnas, «Ver solicitud» o «Ver cliente» y «Cerrar») en lugar del InfoWindow de Google.
- Las píldoras con coordenadas idénticas se reparten en círculo (en píxeles), sin agrupar.
- Causa de los controles invisibles: el CSS usaba `--ag-color-surface`, que no existe; ahora usa `--ag-color-surface-card` y `--ag-color-border-card`.

## Enmienda (2026-12-10, 2): un color por estado, propiedades siempre visibles y paleta sin verdes

- **Propiedades siempre visibles**: se quita del panel de filtros el botón «Propiedades»; los filtros son solo por estado y el texto de ayuda lo dice.
- **Un color distinto por estado**, sin repetir (lo vigila `InicioMapaTest`). «Con ofertas» (`info`) y «Adjudicada» (`primary-2`) eran el mismo azul; `primary-2` y `distintivo-3` son alias de `info` y el mapa no los usa. Se reutilizan los tokens semánticos y distintivos existentes, sin tonos nuevos:

| Estado | Token | Color |
|---|---|---|
| abierta | `accent` | naranja |
| con ofertas | `info` | azul |
| adjudicada | `distintivo-4` | turquesa |
| en ejecución | `distintivo-1` | violeta |
| en reclamo | `warning` | ocre oscuro |
| finalizada | `success` | verde |
| calificada | `distintivo-2` | magenta |
| cancelada | `danger` | vino |

El borrador no se dibuja (usa `distintivo-5` solo para no repetir). Esta tabla sustituye a la del cuerpo del ADR.

- **Paleta de clientes (`ColorDeCliente`), solo para los pines de propiedades**: 16 colores sólidos y saturados del círculo cromático, con buen contraste con el ícono blanco y sobre el satélite: cian, azules, índigos, morados, violetas, magenta, rosa, turquesa oscuro, marrón y pizarra. Regla: **ningún verde ni lima** (matiz 60°-175°), ningún naranja, amarillo, rojo ni vino vivo (reservados al estado: abierta, cancelada) y ningún color repetido; `ColorDeClienteTest` la hace cumplir. Esto sustituye al punto 7, que admitía limas fluorescentes.

## Enmienda (2026-12-21): marcar urgencia sin pisar estado

- **Urgencia separada del estado**: una solicitud «Abierta» urgente NO cambia su tono a `warning` (que es de «En reclamo»); sigue siendo `accent`. La urgencia se marca en la píldora con un anillo/borde `warning` sin relleno adicional, y en el popup con un badge separado «Urgente». Así cada estado mantiene su color único en el mapa.
