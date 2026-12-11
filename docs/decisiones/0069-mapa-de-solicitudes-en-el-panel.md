# ADR 0069 — Mapa de solicitudes en el panel

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0063 (latitud y longitud de los terrenos), ADR 0027 (panel de solicitudes), ADR 0003 (módulos)

## Contexto

El panel solo listaba solicitudes en una tabla: al administrador le faltaba el lugar. Con `sol_terrenos.latitud` y `longitud` indexadas (ADR 0063) se puede pedir «lo que hay en esta área» en SQL.

## Decisión

1. **Una página y un JSON, solo del panel.** `GET /panel/mapa` (página) y `GET /panel/mapa/datos` (GeoJSON de puntos), ambos con el permiso `solicitudes.solicitud.ver` (el mismo del listado, verificado en el controlador y antes de validar el filtro). Nada de esto se expone en `/api` ni entra al contrato OpenAPI.
2. **Un punto por solicitud publicada**, en el centroide de su terreno. El borrador no se muestra; un terreno sin latitud y longitud tampoco. El título del punto es el nombre de la propiedad. La ubicación sale del terreno y, si falta, de la que la solicitud congeló al publicar.
3. **Cuatro grupos de estado**: Solicitudes (abierta, con ofertas), En proceso (adjudicada, en ejecución, en reclamo), Terminados (finalizada, calificada) y Canceladas. Las canceladas empiezan apagadas.
4. **Filtros**: grupos, departamento, provincia (dependiente del departamento), municipio, rango de fechas de publicación y `bbox=minLng,minLat,maxLng,maxLat` (el área visible, filtrada en SQL sobre `latitud`/`longitud`). Un filtro inválido es 422.
5. **El municipio es texto libre**, así que la lista ofrece valores distintos normalizados (sin mayúsculas, acentos ni espacios de más; `NombreDeMunicipio`) y el filtro compara por igualdad normalizada: se buscan los textos escritos que comparten la clave y se filtra con ellos, de modo que sirve igual en SQLite y MariaDB.
6. **Límite de 1000 puntos por respuesta**, los más recientes; si había más, `meta.truncado` es `true` y la página avisa que se afine con filtros o «Buscar en esta área».
7. **La consulta vive en la infraestructura de lectura del módulo Solicitudes** (`LecturaMapaDeSolicitudes`), no en el controlador.
8. **Cliente**: Leaflet con tiles Esri (como el mapa de captura) y `leaflet.markercluster` para agrupar puntos cercanos. El color de cada grupo sale de los tokens de estado del panel; el JS no traduce, recibe los textos por `data-*`.

## Lo que se cuida

- El panel muestra el nombre del cliente en el popup: es personal del panel con permiso de ver solicitudes, igual que en la ficha.
- Con muchos puntos el límite corta por antigüedad; el aviso lo dice y «Buscar en esta área» permite ver el resto por zonas.

**Sustituida por la ADR 0080** (2026-12-10): el mapa pasó a Inicio › Mapas, sin filtros y con propiedades.
