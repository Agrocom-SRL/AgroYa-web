# ADR 0095 — La propiedad es un punto, no un polígono

**Estado:** Aceptada · **Fecha:** 2026-12-17 · **Decide:** el dueño · **Enmienda:** ADR 0016 (dibujo del perímetro en el panel), ADR 0045 (el polígono como verdad geográfica) y ADR 0063 (centro de un `Polygon`) · **Referencia:** ADR 0059 de `AgroYa` (la app registra la propiedad con un punto).

## Contexto

La app registra cada propiedad del cliente con un solo punto: `sol_terrenos.geometria` llega como GeoJSON `Point` con la ubicación de la propiedad. Nadie dibuja lotes, contornos ni polígonos, ni en las apps ni en el panel. Pero varios documentos seguían describiendo «el polígono del lote» como la verdad geográfica, el detalle previo a ofertar con «lotes dibujados» y tareas para dibujar el perímetro. Eso llevó a preguntarle al dueño por polígonos que no existen.

## Decisión

1. **La propiedad es un punto.** Su ubicación es un `Point` (`[longitud, latitud]`) que pone el cliente. No hay dibujo de lotes, contornos ni polígonos, y no se planifica.
2. **El operador ve la ubicación del punto.** Antes de ofertar ve el punto en el mapa, el departamento, la provincia, el municipio y los demás datos del terreno; el domicilio del cliente sigue oculto hasta adjudicar.
3. **Los nombres de polígono que quedan en el código son legado.** `CrearTerrenoRequest` todavía acepta `Polygon`/`MultiPolygon`, `CentroideDeGeometria` calcula su centro y `mapa-punto.js` lo pinta si llega; el openapi y los ejemplos de `docs/api` también los mencionan. No se cambian en esta decisión: se leen como un punto (su centro) y ningún documento nuevo debe tomarlos como una función del producto.
4. **Los documentos vivos hablan de «la ubicación de la propiedad (un punto)».** Los ADR anteriores conservan su texto con una nota de enmienda que remite aquí.

## Consecuencias

- Una tarea que pida dibujar, editar o medir un polígono se descarta por esta decisión.
- Retirar `Polygon`/`MultiPolygon` del contrato y del código queda como limpieza aparte, con su propio cambio de contrato.
