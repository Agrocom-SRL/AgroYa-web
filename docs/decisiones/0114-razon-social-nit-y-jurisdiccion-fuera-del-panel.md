# ADR 0114 — Razón social, NIT y jurisdicción fuera del panel

**Estado:** aceptada, revisable · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Enmienda:** ADR 0078 (puntos 2 a 4)

## Contexto

El cuadro «Datos de empresa» de `/panel/organizacion` mezclaba la presentación de la empresa con datos legales del titular que casi no cambian.

## Decisión

1. El cuadro deja solo **nombre, rubro y logo**. La pestaña «Sitio público» tampoco los muestra en su resumen.
2. Razón social, NIT y jurisdicción se mantienen en `config/legal.php` (y sus variables de entorno) o en la fila de `sec_datos_empresa`, fuera del panel.
3. Guardar el formulario no los toca; si llegan en la petición se ignoran.
4. No cuentan en la completitud del perfil.

## Consecuencias

- El sitio y los documentos legales muestran lo mismo: la cascada de `DatosPublicosDeLaEmpresa` no cambia.
- Para cambiarlos se edita la configuración o la base. Un valor guardado en la base sigue mandando sobre el entorno.
