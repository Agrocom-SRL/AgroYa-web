# ADR 0074: Carga múltiple de documentos desde la oficina y reemplazo a la vista en el panel

- Estado: aceptada
- Relacionada con: ADR 0070 (formatos), ADR 0073 (versiones)

## Contexto
La oficina recibe documentos de identidad por otros canales y hoy no puede subirlos en nombre de la persona, ni ver una versión vigente junto a su reemplazo pendiente.

## Decisión
- Permiso propio y sensible `proveedores.documento.cargar_oficina` (no basta con `ver` ni `revisar`). Las fichas de cliente y operador ofrecen `organisms/carga-documentos`: elegir o arrastrar varios archivos, vista previa antes de subir, asignar el documento de cada uno y una cola con una petición independiente por archivo (progreso, error y reintento por archivo).
- `POST /panel/documentos/subir` recibe UN archivo y usa el mismo caso de uso que la app (`CargarDocumento`) con `origen_subida = oficina`: mismas reglas de formato, peso, límites y versiones, y el mismo aviso cuando se completan los documentos de una cuenta pendiente. Responde JSON por archivo.
- El modal de revisión muestra, para un reemplazo pendiente, la versión vigente al lado; aprobar o rechazar usa el flujo existente (ADR 0073).

## Consecuencias
Quien subió el archivo queda en `subido_por` y en la bitácora; el servidor sigue decidiendo si es versión nueva o reemplazo pendiente.
