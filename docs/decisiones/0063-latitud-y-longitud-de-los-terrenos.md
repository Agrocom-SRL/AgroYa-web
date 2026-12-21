# ADR 0063 — Latitud y longitud de los terrenos (centroide compartido)

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0041 y 0045 (mapa de abiertas), ADR 0003 (módulos), ADR 0055 (MariaDB)

> **Enmienda 2026-12-17:** la propiedad se registra con un punto (su ubicación), no con un polígono; nadie dibuja lotes (ver ADR 0095).

## Contexto

`sol_terrenos.geometria` es un GeoJSON en JSON: sirve para dibujar, no para filtrar. El mapa del panel necesita pedir «los terrenos dentro de esta área» en SQL, sin leer y recorrer el JSON de cada fila. El centro del terreno ya se calculaba, pero dentro de `LecturaMercadoEloquent`, sin que nadie más pudiera usarlo.

## Decisión

1. **`sol_terrenos.latitud` y `longitud`**: `DECIMAL(10,7)` nulos, con el índice compuesto `sol_terrenos_latitud_longitud_index`. Son derivados de `geometria`; nunca son fuente de verdad ni se piden a la app.
2. **Una sola definición del centro**: `CentroideDeGeometria` (Compartido/Dominio), función pura. Promedio de los vértices del anillo exterior de `Polygon`, del primer polígono de `MultiPolygon`, `Feature` y `FeatureCollection`; de un `Point`, el punto. Geometría nula o ilegible da `null`. El mercado la usa y su respuesta no cambia.
3. **Se mantienen al guardar, en el modelo `Terreno`** (evento `saving`): se recalculan al crear y cuando cambia `geometria`, de modo que ningún camino de guardado las deja desfasadas. La eliminación de cuenta, que escribe con consulta directa, las vacía junto con la geometría (ADR 0047).
4. **La migración rellena los terrenos existentes** (también los dados de baja) por lotes con la misma clase; es aditiva, reversible y repetible.
5. **Sin cambio de contrato**: la API pública no expone `latitud`/`longitud`.

## Lo que se cuida

- El centro es aproximado (promedio de vértices, no centro de masa): basta para ubicar un pin y filtrar por área, no para medir.
- Un terreno sin geometría queda con `latitud`/`longitud` nulas y no aparece en los filtros por área.
