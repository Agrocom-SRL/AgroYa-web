# ADR 0054 — Documentos del proveedor: selfie y cédula anverso y reverso, sin licencia

**Estado:** aceptada, revisable · **Fecha:** 2026-12-01 · **Decide:** el dueño · **Sustituye:** ADR 0053 en qué documentos se piden (punto 1) y cuáles son obligatorios (punto 3), y en la licencia declarada al registrar un proveedor independiente (punto 6).

## Contexto

El ADR 0053 dejó dos documentos: la cédula de identidad (obligatoria, una foto) y la licencia de conducir (opcional). En la práctica la licencia no se exige a nadie, un solo lado de la cédula no basta para que quien revisa compare datos y rostro, y el operador no tenía una foto suya de respaldo.

## Decisión

1. **Tres fotos obligatorias**, para el proveedor y para el operador: `selfie` (selfie del operador), `cedula_anverso` (cédula de identidad, anverso) y `cedula_reverso` (cédula de identidad, reverso). JPG, PNG o WebP, como hasta ahora; no PDF (formatos ampliados y PDF para la cédula por el ADR 0070). Un sujeto solo se aprueba con las tres aprobadas y vigentes; el dron sigue sin documentos.
2. **La licencia de conducir sale** de los documentos: deja de ser un tipo de `TipoDocumento`, de la API de documentos y de los requisitos. También sale del registro del proveedor independiente (`POST /api/proveedores/registro` y el alta a mano del panel): ya no se piden ni se aceptan `licencia_numero`, `licencia_vence` ni `categoria_habilitacion`. Las columnas de `prv_operadores` se conservan, nulables y sin uso en ese registro (invariante 15: sin `DROP`). El alta de un operador por un proveedor tercero no cambia en este ADR.
3. **La selfie se toma con la cámara de la app**, que no ofrece galería. El servidor no puede probar que la foto vino de la cámara y no lo finge: valida solo tipo y tamaño de imagen, como cualquier documento. La garantía real sigue siendo la revisión humana.
4. **No se mezcla con la verificación de identidad de la cuenta** (ADR 0046, módulo Seguridad): esa selfie y ese documento son la verificación de la cuenta; esta selfie y esta cédula son documentos de respaldo del proveedor o del operador, en `prv_documentos`. Cada cuenta sube su propia verificación y sus propios documentos, sin reutilizar nada de la otra.
5. **Datos personales (invariante 13):** la selfie y la cédula las ve solo quien revisa, con el permiso `proveedores.documento.ver` (y `.descargar` para bajarlas); cada acceso queda en la bitácora (quién, cuándo, qué registro) y su contenido y nombre de archivo nunca van a logs ni a la bitácora. La eliminación de la cuenta los purga con su archivo (ADR 0047).
6. **Vencimiento:** ninguno de los tres vence por sí mismo. El `vence_en` sigue siendo opcional; si se informa, rigen los avisos a 30 y 7 días y la suspensión al vencer (módulo Notificaciones, sin cambios).
7. **Datos existentes (solo de prueba, invariante 15):** la migración `2026_12_26_100000` renombra `cedula_identidad` a `cedula_anverso` y marca con `deleted_at` las filas de `licencia_conducir` (sin borrar filas ni archivos). Quien ya tenía la cédula queda con la selfie y el reverso por subir. El `CHECK` de `tipo` admite el catálogo vigente más los tipos retirados que conservan las filas con borrado lógico.

## Consecuencias

- Las apps piden tres fotos; el proveedor independiente se registra sin datos de licencia.
- El contrato cambia: el enum `tipo` de `/api/proveedores/documentos`, `documentos_faltantes` de `/api/proveedores/mi-proveedor`, y se retiran tres campos del registro. Las apps con la versión anterior que envíen `cedula_identidad` o `licencia_conducir` reciben 422.

**Enmienda (2026-12-21), punto 6.** Decisión del dueño: toda cuenta de campo es operador (ADR 0101), sin «categoría de habilitación» ni «licencia». El punto 6 decía que las columnas `licencia_numero`, `licencia_vence` y `categoria_habilitacion` de `prv_operadores` se conservaban, nulables y sin `DROP` (invariante 15), porque las seguía pidiendo el alta de un operador por su encargado. Esa alta deja de pedirlas también, así que las tres columnas se respaldan en `respaldo_prv_operadores_licencias` y se retiran de `prv_operadores` con `DROP COLUMN`. Una app anterior que las envíe (en el registro o en el alta de un operador) las ve ignoradas, sin `422`.
