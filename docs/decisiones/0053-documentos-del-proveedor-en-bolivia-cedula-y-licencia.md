# ADR 0053 — Documentos del proveedor en Bolivia: cédula y licencia

**Estado:** aceptada, revisable · **Fecha:** 2026-12-01 · **Decide:** el dueño · **Modifica:** ADR 0032 (política de verificación de proveedores) en el catálogo de documentos. **Sustituido en el punto 1 (qué documentos) y en el 3 (requisitos) por el ADR 0054:** los documentos pasan a ser selfie y cédula anverso y reverso, y la licencia sale. Siguen vigentes el retiro de los documentos del dron y los puntos 2, 4 y 5. **El formato (punto 1: «no PDF») lo sustituye el ADR 0070:** se aceptan más formatos de imagen y PDF.

## Contexto

La política de verificación pedía al proveedor, al operador y al dron documentos pensados para otro marco normativo: seguro de responsabilidad civil, habilitación y registro del dron, certificado de fumigación y antecedentes. En Bolivia el trámite que el proveedor puede cumplir desde su celular es otro: su cédula de identidad y, si la tiene, su licencia de conducir.

## Decisión

1. **Solo dos documentos del proveedor y del operador**, ambos como fotos (JPG, PNG o WebP, lo que acepta el módulo de medios; no PDF): `cedula_identidad` (cédula de identidad, **obligatoria**) y `licencia_conducir` (licencia de conducir, **opcional**). Son los códigos que envía y lee la app. Se renombran los anteriores `identidad` y `licencia_operador` en el catálogo `TipoDocumento`, en la validación, en el contrato y en las filas guardadas (la migración los mapea). El `tipo` de la API de documentos solo admite estos dos.
2. **El dron no lleva documentos.** Se retira `POST /api/proveedores/drones/{id}/documentos` (ruta, método del controlador y su sección del contrato), la sección de documentos de la ficha del dron en el panel, el motivo de no aptitud `documentos_dron_incompletos` y el listener de Flota que suspendía al dron al vencer un documento. Las fotos del dron (`/api/proveedores/drones/{id}/fotos`) se conservan y siguen siendo lo que se exige para aprobarlo.
3. **Requisitos de aprobación:** `proveedor` = `cedula_identidad`, `operador` = `cedula_identidad`, `dron` = ninguno. Un proveedor puede ser aprobado con su cédula y su verificación de identidad (selfie y documento), sin documentos del dron. La licencia nunca bloquea una aprobación.
4. **El vencimiento es opcional** para los dos documentos y la app ya no lo envía al subir. Si se informa, siguen los avisos a 30 y 7 días y la suspensión al vencer.
5. **Datos existentes.** La migración `2026_12_23_100000_retira_tipos_de_documento_del_proveedor` renombra los códigos viejos y no borra filas ni archivos: marca con `deleted_at` (borrado lógico) las filas de tipos retirados y todas las de sujeto `dron`, de modo que salen de las lecturas, de los faltantes y de los vencimientos pero la auditoría las conserva. El `CHECK` de `tipo` admite el catálogo vigente y los tipos retirados, porque esas filas conservan su tipo; el código es quien restringe el catálogo vigente. Reversible: `down()` devuelve a la vista esas mismas filas.
6. **Sin cambios (hasta el ADR 0054, que la retira del registro del proveedor independiente)** en la licencia declarada al registrar un operador (`licencia_numero`, `licencia_vence`, `categoria_habilitacion`): son datos del registro, no documentos.

## Consecuencias

- Las apps piden dos fotos en vez de una lista de PDF; el proveedor no queda frenado por papeles que no puede conseguir.
- Reabrir un requisito es agregar un valor a `TipoDocumento` y a `proveedores.documentos_requeridos`; el panel y la API lo toman del catálogo.
