# ADR 0078 — Datos de empresa unificados: sin tab de facturación, jurisdicción en el panel

**Estado:** aceptada, revisable; enmendada por el ADR 0114 (el panel ya no edita razón social, NIT ni jurisdicción) · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0016 (configuración del sistema), ADR 0019 (logo de la empresa), ADR 0077 (documentos legales)

## Contexto

`/panel/organizacion` tenía un tab «Facturación» que guardaba en `sec_datos_fiscales` (fila única) razón social, NIT, domicilio fiscal, actividad económica y leyenda al pie. No existe módulo de facturación y solo razón social y NIT se leían (`DatosPublicosDeLaEmpresa`, para el pie del sitio y los documentos legales, con respaldo en `config/legal.php`). La jurisdicción (tribunales competentes de los textos legales) solo se podía fijar con `LEGAL_JURISDICCION` en `.env`.

## Decisión

1. **Se quita el tab «Facturación»** y con él el modelo `SecDatosFiscales`, su request, la acción `GuardarDatosFiscales`, la ruta `panel.organizacion.facturacion.actualizar`, los textos y las pruebas. Domicilio fiscal, actividad económica y leyenda se descartan: no tenían consumidor.
2. **Razón social y NIT pasan a `sec_datos_empresa`**, opcionales, en el tab «Empresa» (antes «Organización»). Vacíos, el sitio y los documentos legales siguen cayendo a `config/legal.php`.
3. **Jurisdicción** (opcional) se agrega a `sec_datos_empresa`. La cascada es panel, luego `.env` (`LEGAL_JURISDICCION`), luego se omite la cláusula de tribunales. `DatosPublicosDeLaEmpresa` la resuelve y la vista legal la lee de ahí.
4. **Completitud del perfil:** cuentan razón social y NIT; la jurisdicción no, porque es un dato legal con respaldo en el entorno y no de presentación.
5. **Migración** `2027_01_09_100000_unifica_datos_fiscales_en_datos_empresa`: agrega las columnas, copia razón social y NIT desde `sec_datos_fiscales` y elimina esa tabla. `down()` la recrea y devuelve razón social y NIT. Aplica la excepción del invariante 15 mientras no haya datos reales: no hay `respaldo_*` del domicilio, la actividad ni la leyenda.
6. **`/panel/avisos`** pasa a llamarse «Historial de notificaciones» (menú, título y subtítulo). Es una bitácora de solo lectura de `ntf_notificaciones`; la atención va por Soporte y Reclamos. No cambian la URL ni el permiso `notificaciones.aviso.ver`.

## Consecuencias

- Si algún día se factura, se decide con su propio ADR y su propia tabla.
- Cada dato de la empresa vive en un solo lugar del panel.
