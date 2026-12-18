# ADR 0096 — Reorganización del panel: Cuentas, Verificación y Atención

**Estado:** Aceptada · **Fecha:** 2026-12-18 · **Decide:** el dueño · **Enmienda:** ADR 0003 (un módulo nuevo, `Verificacion`), ADR 0046 (una aprobación por cuenta) · **Referencia:** [`docs/diseno/reorganizacion-panel.md`](../diseno/reorganizacion-panel.md) (plan por fases, inventario y tablas de migración).

## Contexto

El sidebar del panel mezcla módulos de código con tareas de la oficina. Clientes vive en Atención y depende de Proveedores para ver sus documentos; «Documentos» está bajo Proveedores aunque revisa la selfie y el carnet de todas las cuentas; las fotos de los drones no tienen bandeja; Soporte y Reclamos no distinguen quién los abrió; y «Proveedores» y «Operadores» listan a la misma persona (el independiente es titular y operador) con dos aprobaciones. Además, la app operador no pregunta el tipo de proveedor y el servidor guarda siempre `independiente`, así que «Proveedores» expone una tabla interna como si fuera un tipo de cuenta. Los principios son alta cohesión y bajo acoplamiento.

## Decisión

1. **Sidebar › Cuentas = Clientes · Operadores · Drones.** El ítem «Proveedores» desaparece del panel como concepto visible. Operadores lista una fila por cuenta de la app operador, sin duplicar. Su ficha absorbe la del proveedor: datos, documentos, drones, aprobación y, si es encargado de una empresa, sus operadores vinculados. La tabla `prv_proveedores` sigue por dentro (ofertas, drones, calificaciones y bloqueos apuntan a ella) y el contrato de la API no cambia.
2. **Una sola aprobación por cuenta.** Aprobar a un operador independiente (titular) aprueba en el mismo paso a su proveedor. El operador vinculado a una empresa tiene su propia aprobación.
3. **Empresa = dato de referencia opcional que declara la persona**, en las dos apps (cliente: razón social opcional; operador: «Empresa (opcional)»). No es obligatoria, no se exige registrar la organización y no se fusionan duplicados. El panel la muestra y filtra por persona o empresa. «Propio de Agrocom» lo marca solo la oficina en el panel; las apps nunca muestran ni mencionan a Agrocom.
4. **Los documentos de identidad pasan a un módulo de dominio nuevo, `Verificacion`.** El código de documentos sale de Proveedores; Clientes y Proveedores lo consumen por contrato y no importan vistas ni modelos ajenos. La tabla `prv_documentos` se renombra `ver_documentos` (prefijo `ver_` según `docs/base-de-datos/convencion.md`, que se actualiza junto con `ConvencionEsquema::PREFIJOS`).
5. **Permisos.** `proveedores.documento.{ver,revisar,descargar,eliminar,cargar_oficina}` pasan a `verificacion.documento.*`. `flota.dron.revisar_foto` se unifica con `verificacion.foto_dron.revisar` y se agrega `verificacion.foto_dron.ver`. `proveedores.documento.cargar` (permiso de las apps) no cambia. La migración copia antes de dar de baja, para que ningún rol pierda acceso.
6. **Extras incluidos.** Etiqueta «Nunca ingresó» (`correo_verificado_en` nulo) en los listados y fichas de Cuentas; sección «Dispositivos» con las sesiones de `sec_tokens_dispositivo` (vivas y revocadas), sin historial de ingresos ni ubicación; sección «Datos complementarios» con «Sin completar» y la lista de lo que falta, que solo informa y no bloquea la aprobación.
7. **Fases, cada una un PR:** F1 menú y rutas con `301` (con Proveedores todavía bajo Cuentas, de forma transitoria) · F2a módulo `Verificacion` (mover el código y renombrar la tabla) · F2b bandeja de fotos de drones · F3 filtro «Cliente / Operador» en Atención · F4 migración de permisos y unificación · F5 ficha única de Operadores con aprobación única, sin «Proveedores» en el menú (con `301` de sus rutas `GET` a la ficha del operador titular) · F6 extras · F7 campo de empresa opcional en el registro (API, y después las dos apps).

## Consecuencias

- Las rutas `GET` viejas responden `301` durante al menos un release; las de escritura se renombran junto con sus formularios.
- El campo de empresa es opcional y las apps ya publicadas no lo envían: el cambio de contrato (F7) se publica antes que las apps y es compatible hacia atrás.
- Un cambio que toque las apps y, por ellas, las tiendas, no entra sin pasar por F7 y su contrato.
- Cada fase lleva su migración idempotente con `down()`, probada contra MariaDB con `bin/probar-esquema-mariadb`.
