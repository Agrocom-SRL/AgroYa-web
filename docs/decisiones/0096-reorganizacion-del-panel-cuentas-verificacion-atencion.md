# ADR 0096 — Reorganización del panel: Cuentas, Verificación y Atención

**Estado:** Aceptada · **Fecha:** 2026-12-18 · **Decide:** el dueño (revisada el 2026-12-18 con el análisis de las dos apps) · **Enmienda:** ADR 0003 (un módulo nuevo, `Verificacion`), ADR 0046 (una aprobación por cuenta) · **Referencia:** [`docs/diseno/reorganizacion-panel.md`](../diseno/reorganizacion-panel.md) (plan por fases, inventario y tablas de migración).

## Contexto

El sidebar del panel mezcla módulos de código con tareas de la oficina. Clientes vive en Atención y depende de Proveedores para ver sus documentos; «Documentos» está bajo Proveedores aunque revisa la selfie y el carnet de todas las cuentas; las fotos de los drones no tienen bandeja; Soporte y Reclamos no distinguen quién los abrió; y «Proveedores» y «Operadores» listan a la misma persona (el independiente es titular y operador) con dos aprobaciones. Además, la app operador no pregunta el tipo de proveedor y el servidor guarda siempre `independiente`, así que «Proveedores» expone una tabla interna como si fuera un tipo de cuenta. Los principios son alta cohesión y bajo acoplamiento.

## Decisión

**Principio rector: todo lo que la persona crea o ve en las apps se puede ver en el panel.** Cada ficha de cuenta (cliente u operador) tiene estas secciones: Datos y empresa de referencia · Verificación y documentos · Propiedades (cliente) o Drones y operadores vinculados (operador) · Solicitudes u ofertas · Calificaciones y sanciones · Bloqueos del chat · Dispositivos y sesiones (de `sec_tokens_dispositivo` y `ntf_dispositivos`, con un botón para cerrar una sesión, auditado) · Notificaciones y disponibilidad (preferencias de `ntf_preferencias_avisos` y `neg_preferencias`; del operador, además, disponibilidad y filtros de departamentos y hectáreas) · Términos aceptados (`sec_aceptaciones`) · Eliminación de cuenta (`sec_eliminaciones`). Hoy el panel no muestra sesiones, aceptaciones, eliminaciones, preferencias, disponibilidad, filtros del operador, bloqueos, fotos del terreno, foto de perfil ni la lista de propiedades; ni las reprogramaciones y rescisiones mutuas, que además las apps no usan (API sin uso en las apps, a revisar).

1. **Sidebar final.** Inicio: Tablero · Mapa. Mercado: Solicitudes · Métricas · Calificaciones · Sanciones · Cultivos. **Cuentas: Clientes · Propiedades · Operadores · Drones** (Proveedores es transitorio hasta F5). **Verificación: Documentos · Fotos de drones · Cambios de datos** (Cambios de datos sale de Atención porque es una aprobación, no una conversación). **Atención: Soporte · Reclamos · Reportes del chat.** Seguridad: Usuarios · Roles · Bitácora. Sistema: Organización · Notificaciones · Configuración. El ítem «Proveedores» desaparece como concepto visible; Operadores lista una fila por cuenta de la app operador y su ficha absorbe la del proveedor. La tabla `prv_proveedores` sigue por dentro y el contrato de la API no cambia.
2. **Una sola aprobación por cuenta.** Aprobar a un operador independiente (titular) aprueba en el mismo paso a su proveedor. El operador vinculado a una empresa tiene su propia aprobación.
3. **Empresa = dato de referencia opcional que declara la persona**, en las dos apps (cliente: razón social opcional; operador: «Empresa (opcional)»). No es obligatoria, no se exige registrar la organización y no se fusionan duplicados. El panel la muestra y filtra por persona o empresa. «Propio de Agrocom» lo marca solo la oficina en el panel; las apps nunca muestran ni mencionan a Agrocom (se corrigen el nombre de dispositivo «Agrocom cliente» y los textos «administrador de Agrocom» y «equipo de Agrocom»; los textos legales donde Agrocom SRL figura como titular no cambian).
4. **Propiedades** es un ítem de Cuentas: la página `/panel/cuentas/propiedades` con listado, filtros por departamento y provincia, mapa y ficha (datos, punto en el mapa, cliente dueño, fotos del terreno y solicitudes de esa propiedad). La propiedad es del cliente igual que el dron es del operador. **No hay control de duplicados**: la propiedad queda libre y el sistema no marca ni bloquea nada por cercanía.
5. **Documentos de identidad en el módulo `Verificacion`.** El código de documentos sale de Proveedores; Clientes y Proveedores lo consumen por contrato y no importan vistas ni modelos ajenos. La tabla `prv_documentos` se renombra `ver_documentos` (prefijo `ver_` según `docs/base-de-datos/convencion.md`, que se actualiza junto con `ConvencionEsquema::PREFIJOS`). La app cliente pide selfie y documento en Perfil › «Verificación de identidad», no en el registro, pero sin aprobación no publica; Verificación › Documentos sirve para las dos apps.
6. **Permisos.** `proveedores.documento.{ver,revisar,descargar,eliminar,cargar_oficina}` pasan a `verificacion.documento.*`. `flota.dron.revisar_foto` se unifica con `verificacion.foto_dron.revisar` y se agrega `verificacion.foto_dron.ver`. `proveedores.documento.cargar` (permiso de las apps) no cambia. La migración copia antes de dar de baja, para que ningún rol pierda acceso.
7. **Atención responde a las personas.** Soporte envía aviso por push y campana cuando escribe en un reclamo (hoy no se envía). Al resolver un reporte del chat, la oficina avisa a quien reportó («Revisamos tu reporte», sin el detalle de la sanción). Se quita la categoría «Reclamo» del ticket de soporte: un reclamo sobre un trabajo va solo por Reclamos; el ticket queda con consulta, problema técnico, queja y sugerencia.
8. **Extras incluidos.** Etiqueta «Nunca ingresó» (`correo_verificado_en` nulo) en listados y fichas de Cuentas; la sección «Dispositivos y sesiones» sin historial de ingresos ni ubicación; «Datos complementarios» con «Sin completar» y lo que falta, que solo informa y no bloquea la aprobación.
9. **Fases, cada una un PR:** F1 menú y rutas con `301` (PR #622, ya con Cambios de datos en Verificación) · F2a módulo `Verificacion` · F2b bandeja de fotos de drones · F3 Atención (filtro Cliente / Operador y los avisos del punto 7) · F4 permisos · F5 ficha única de Operadores · F6 secciones de la ficha de cuenta (principio rector) · F7 Cuentas › Propiedades · F8 empresa opcional en el registro.

## Matriz apps ↔ panel

| Función de la app | Dónde se ve en el panel (fase) |
|---|---|
| Datos de la cuenta, foto de perfil, empresa | Ficha de Clientes u Operadores (F6, F8) |
| Selfie y documento de identidad | Verificación › Documentos y la ficha (F2a) |
| Propiedades del cliente y fotos del terreno | Cuentas › Propiedades y ficha del cliente (F7) |
| Drones y sus fotos | Cuentas › Drones; Verificación › Fotos de drones (F2b) |
| Solicitudes, ofertas, trabajos | Mercado › Solicitudes y la ficha de la cuenta (F6) |
| Calificaciones y penalizaciones | Mercado › Calificaciones y Sanciones; ficha (F6) |
| Bloqueos del chat y reportes | Ficha (F6); Atención › Reportes del chat (F3) |
| Soporte y reclamos | Atención › Soporte y Reclamos, con los avisos de respuesta (F3) |
| Cambio de celular, correo o datos | Verificación › Cambios de datos (F1) |
| Sesiones y dispositivos | Ficha › Dispositivos y sesiones, con cierre auditado (F6) |
| Preferencias de avisos, disponibilidad, filtros del operador | Ficha › Notificaciones y disponibilidad (F6) |
| Términos aceptados | Ficha › Términos aceptados (F6) |
| Eliminación de cuenta | Ficha › Eliminación de cuenta (F6) |
| Reprogramaciones y rescisiones mutuas | Sin uso en las apps: API a revisar |

## Consecuencias

- Las rutas `GET` viejas responden `301` durante al menos un release; las de escritura se renombran junto con sus formularios.
- El campo de empresa es opcional y las apps ya publicadas no lo envían: el cambio de contrato (F8) se publica antes que las apps y es compatible hacia atrás.
- Un cambio que toque las apps y, por ellas, las tiendas, no entra sin pasar por F8 y su contrato.
- Cada fase lleva su migración idempotente con `down()`, probada contra MariaDB con `bin/probar-esquema-mariadb`.
