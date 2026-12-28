# ADR 0091 — Fotos del dron libres, sin tipos ni datos de registro

**Estado:** Aceptada · **Fecha:** 2026-12-17 · **Decide:** el dueño · **Modifica:** ADR 0042 (fotos del dron) · **Relacionada con:** ADR 0090 (dron sin datos de registro), ADR 0055 (MariaDB, invariante 15). Contraparte en la app: ADR 0054 de `AgroYa`.

## Contexto

Tras el ADR 0090 el dron ya no lleva datos de registro, pero sus fotos seguían con tipo (`flo_dron_fotos.tipo`) y la aprobación exigía tres fotos de tipos fijos, una de ellas de un dato de identificación del equipo. En las pruebas en producción los operadores avisaron que ese dato no siempre existe y que lo que hay es privado de cada piloto. El dueño no quiere que la plataforma pida, nombre ni guarde datos de registro o de propiedad del dron, para no tener problemas de privacidad con las tiendas (Google y Apple). La identidad la cubre la verificación de la persona: selfie y cédula, anverso y reverso, que no cambian.

## Decisión

1. **Las fotos del dron son libres.** El proveedor sube las fotos de su dron que quiera, sin tipo ni etiqueta. La plataforma no pide ni menciona en ningún texto, API, panel ni documento datos de registro o de propiedad del dron.
2. **API.** `POST /api/proveedores/drones/{id}/fotos` recibe solo `archivo` (multipart). Un `tipo` que mande una app anterior se ignora: no se valida ni se guarda. El esquema `FotoDeDron` y las fotos del dron en la comparación de ofertas dejan de tener `tipo`.
3. **Mínimo.** Para aprobar el dron basta con **una foto aprobada**. En el registro guiado, `siguiente_paso` deja de ser `subir_fotos_dron` en cuanto algún dron vivo del proveedor tiene **una foto subida** (en revisión o aprobada; una rechazada no cuenta). El error al aprobar sin fotos conserva su clave (`flota.errores.fotos_incompletas`, campo `fotos`) y ya no nombra tipos. Se retira el parámetro `flota.fotos_obligatorias` (`FLOTA_FOTOS_OBLIGATORIAS`).
4. **Panel.** La ficha del dron rotula las fotos por su orden («Foto 1», «Foto 2»…) y avisa si el dron todavía no tiene ninguna aprobada.
5. **Migraciones.** `2027_01_19_100000_crea_respaldo_flo_dron_fotos` copia el tipo de cada foto a `respaldo_flo_dron_fotos` (invariante 15: ya hay datos reales). `2027_01_19_100100_retira_tipo_de_flo_dron_fotos` quita el CHECK del tipo en MariaDB y la columna; su `down()` la devuelve nullable con los valores del respaldo y el CHECK.

## Fuera de alcance

- Los documentos de identidad del proveedor y del operador (selfie, cédula anverso y reverso, ADR 0054 de la API) no cambian.
- El límite de fotos por dron (`medios.limites.por_entidad.dron_fotos`) y el tamaño máximo siguen igual.

## Consecuencias

- El registro del dron pide menos y no expone datos privados del piloto.
- El administrador decide con las fotos que el proveedor eligió; si no le alcanzan, rechaza con motivo y el proveedor sube otras.
- La app deja de pedir fotos por tipo en su propio cambio (ADR 0054 de `AgroYa`), que consume este contrato.

## Nota (2026-12-28, ADR 0103)

La foto aprobada deja de ser requisito para aprobar el dron; que falte es un aviso. Detalle en el [ADR 0103](0103-el-administrador-aprueba-todo-sin-restricciones.md).
