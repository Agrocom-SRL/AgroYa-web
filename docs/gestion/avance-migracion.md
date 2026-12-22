# Avance de la migración: panel por ADR 0096, sincronía web ↔ apps y arquitectura compartida de las apps

Bitácora viva de la migración que el dueño marcó como crucial: el panel se reorganiza (ADR 0096) y muestra todo lo que las apps tienen; las apps (`agroya`, cliente y operador) comparten sus flujos en `nucleo` (ADR 0060 de `agroya`); web y apps se sincronizan (ADR 0099) y la verificación de identidad usa un solo endpoint (ADR 0100). Cada PR que avance una fase actualiza este archivo; es la memoria del trabajo cuando se condensan las conversaciones. El estado de la API está en [`estado-api.md`](estado-api.md).

Última actualización: 2026-12-21/22, segunda tanda de la noche (revisado contra `git` y `gh` de los dos repos; títulos de PR con `gh pr view --json title`).

> **Para retomar en otra sesión:** lee primero «[Cómo retomar](#cómo-retomar)» y «[Lo que falta por eje](#lo-que-falta-por-eje)». Esas dos secciones dicen qué hacer y con qué reglas; el resto del archivo es la historia que las respalda. Verifica siempre contra `git` y `gh`, nunca contra este archivo ni contra la memoria: lo que diga aquí puede haber cambiado.

## Avance medido (corte 2026-12-21, noche)

La migración arrancó el jueves 2026-12-17 con el plan del panel (#612) y el ADR 0096 (#620, viernes 18). Sábado y domingo no hubo trabajo. Se cuentan entregas cerradas por fase (✅ = 1, 🟡 con parte fusionada = ½), no PR. El punto 4 del ADR 0099 (escala de la tasa) queda **saltado por decisión del dueño** y sale de la cuenta.

| Frente | Hecho | Total | % | Tarde |
|---|---|---|---|---|
| ADR 0096 — panel (F1, F2a, F2b, F3 a F8) | 9 | 9 | 100 % | 100 % |
| ADR 0099 — sincronía web ↔ apps (puntos 1 a 3 y 5 a 7) | 6 | 6 | 100 % | 57 % |
| ADR 0101 — toda cuenta es operador (ADR y equipo, ficha, licencia y categoría, documentos como `operador`, `tercero` y `propio`) | 5 | 5 | 100 % | 50 % |
| ADR 0100 — verificación única (F-A a F-G) | 6,5 | 7 | 93 % | 43 % |
| ADR 0060 de `agroya` — flujos compartidos (0, 1a, 1b, 1c, 2 a 8) | 10,5 | 11 | 95 % | 68 % |
| **Total** | **37** | **38** | **≈ 97 %** | ≈ 67 % |

**Ojo:** este porcentaje cuenta las **fases** de cada ADR, no la **deuda estructural**. Las fases están casi cerradas, pero las listas de deuda todavía no llegan a cero. Lo que falta de verdad está en «Lo que falta por eje».

Lo que falta para el 100 %:
- **ADR 0060, fase 4:** la «una sola puerta HTTP» está en agroya #478, con la suite completa en verde. Solo la frena el análisis estático de develop, roto por un import sin uso que dejó #463; lo arregla agroya #479.
- **ADR 0060, fase 8:** catálogo de componentes y alarma compartida, en curso.
- **ADR 0100, F-F:** la app ya usa `/api/verificacion` (agroya #474). Falta retirar las rutas viejas, que se hace al subir la versión mínima de las apps.

En curso al corte, fuera de la cuenta:
- el aviso dedicado `solicitud_republicada` en la app;
- los ejemplos de la API regenerados en un PR aparte;
- `POST /api/proveedores/mi/reenviar` idempotente tras el reenvío automático de #692.

**Fecha estimada:** lo de código queda listo para el release el **martes 2026-12-23**, si no aparecen decisiones nuevas. Es una estimación, no una medición. **El release a master lo publica el dueño:** beta sigue en v1.0.3 sin nada de esto, y después hay que correr `agroya:equipos-de-independientes` en beta.

## Cómo retomar

1. **Repos:**
   - web: `/Applications/MAMP/htdocs/AgroYa-web` (`Agrocom-SRL/AgroYa-web`);
   - app: `/Users/miguel/Applications/Flutter/AgroYa` (`Agrocom-SRL/AgroYa`).
2. **Plan vigente:** ADR 0096 (panel), ADR 0099 (sincronía web ↔ apps; **el punto 4 está saltado** por decisión del dueño), ADR 0100 (`/api/verificacion`), ADR 0101 (toda cuenta de campo es operador; Agrocom es solo preferencia de filtro con `prv_proveedores.tipo = 'propio'`), ADR 0060 de la app (flujos compartidos en `lib/nucleo`).
3. **Reglas:**
   - **Ramas:**
     - Cada cambio en una rama `feature/` o `fix/` creada desde `origin/develop`, en su propio worktree.
     - Nunca trabajar sobre develop ni master. Nunca force push.
     - Commits en español, en imperativo y sin `Co-Authored-By`.
   - **PR:**
     - **Todo PR lleva `--base develop`.** La rama por defecto del repo web es master, y #693 y #694 cayeron ahí por omisión (ver «Incidente de master»).
     - Nunca un PR en borrador.
   - **Pruebas:** solo las afectadas; si pasan de unos 30 archivos, acotar por ruta. Esta Mac no tiene `timeout`: usar `perl -e 'alarm N; exec @ARGV'`.
   - **Agentes:**
     - En segundo plano, con un tope duro de 30 minutos.
     - Su reporte no prueba nada: se verifican PR, checks y archivos.
     - Lo visual se da por bueno solo con capturas.
   - **Esperas de CI:** siempre en segundo plano. Si el CI se vuelve a correr sin haber actualizado la rama, repite el mismo commit de fusión. Para que tome un arreglo de develop: `gh pr update-branch <n>`.
4. **Primer paso de cada sesión:**
   - `gh pr list --state open` en los dos repos.
   - `git log --oneline origin/develop..origin/master` en web.
   - Leer la lista de abajo en orden.

## Lo que falta por eje

Medido el 2026-12-21 al cierre sobre `origin/develop`. Cada ítem dice cómo medirlo de nuevo.

### Eje 1 — agroya-web: módulos, menú y base de datos (ADR 0096, 0100 y 0101)

**Hecho:**
- **El menú y la estructura del panel del ADR 0096 están completos:** F1 a F8. Las rutas viejas redirigen con 301.
- **El módulo `Verificacion` es dueño de los documentos:** la tabla `ver_documentos` (antes `prv_documentos`) y el endpoint único `/api/verificacion`.
- **No hay acoplamiento entre módulos:** las dos listas de excepciones de `tests/Unit/AcoplamientoEntreModulosTest.php` están vacías y solo pueden achicarse.

**Falta,** por orden de valor. La «Excepción vigente» del invariante 15 permite reconsolidar el esquema mientras beta tenga solo datos demo. **Conviene hacer estos cambios de base antes del primer usuario real.**
1. **Que la base rechace de una vez el sujeto `proveedor` en documentos. 🚫 BLOQUEADO, espera decisión del dueño (noche 2026-12-21/22).**
   - El CHECK `ver_documentos_sujeto_tipo_check` todavía admite `'proveedor'`, aunque #679 migró todo a `operador`. Mientras lo admita, el error de antes (documentos del independiente guardados con el sujeto equivocado) puede volver.
   - **Por qué sigue abierto:** un titular de un proveedor `tercero` o `propio` que **no es él mismo un operador** todavía guarda sus documentos con el sujeto `'proveedor'`. Lo escriben el adaptador `DocumentosController` (panel) y `SubirDocumentoDePanelRequest`, que siguen admitiendo `sujeto_tipo: 'proveedor'` para ese caso. #704 (esta noche) extendió la equivalencia proveedor↔operador a `tercero` y `propio` con titular-operador, pero no cierra el caso del titular que no opera.
   - **Opciones para el dueño:** (a) crear una fila de operador para todo titular, aunque no opere, solo para que tenga dónde guardar sus documentos; (b) mantener `'proveedor'` como sujeto válido para ese caso, documentado como excepción permanente; (c) un sujeto nuevo (p. ej. `titular`) distinto de `operador` y de `proveedor`.
   - Acción, una vez decidido: sacar (o no) `'proveedor'` del CHECK, con una migración y su `down()` probado en MariaDB.
2. **Retirar `SujetosEquivalentes`,** el puente proveedor ↔ operador de #658 (extendido en #704).
   - Con los documentos ya migrados a `operador`, no hace falta para el operador que sí opera; sigue haciendo falta para el titular que no, hasta que el punto 1 se resuelva.
   - Hoy lo usan 8 archivos de `Proveedores` y `Verificacion`. Medir con: `grep -rl SujetosEquivalentes app`.
   - Retirarlo depende del punto 1 (bloqueado).
3. **Retirar las rutas obsoletas `/api/proveedores/documentos*`** (F-F).
   - Ya responden con `Deprecation`/`Link` (#692).
   - Se retiran cuando la versión mínima de las apps (`/api/apps/version`, ADR 0099 punto 1) sea una que ya use `/api/verificacion`, es decir, una que incluya agroya #474.
4. **Reparar `bin/generar-ejemplos`. ✅ Hecho en #702** (cuentas por correo verificado en vez de `POST /api/auth/token`, retirado en #563).
   - **Pendiente:** correr el generador y regenerar `docs/api/ejemplos/` de verdad; los que hay siguen viejos (cumplen el contrato, `tests/Unit/Contrato`, pero faltan los de `/api/cuenta/eliminacion` y `/api/cuenta/trabajos-en-curso/baja`). Queda en un PR aparte.
5. **El nombre «proveedor» en tablas y rutas internas** (`prv_*`, `/api/proveedores/*`) se queda: el ADR 0101 lo mantiene como registro técnico. No se renombra salvo una decisión nueva del dueño.

### Eje 2 — agroya: páginas y componentes comunes entre cliente y operador (ADR 0060)

Se mide con `test/arquitectura/flujos_compartidos_test.dart`. Sus listas de deuda solo pueden bajar.

| Deuda | Fase 0 | Hoy | Qué es |
|---|---|---|---|
| `_deudaClasesGemelas` | 45 | 22 clases | Widgets con el mismo nombre escritos dos veces, uno por app |
| `_deudaFlujosEnApps` | 25 | 7 archivos | Flujos que deberían vivir en `nucleo` y siguen en cada app |
| `_deudaPuertasHttp` | 1 | 0 | Clientes HTTP fuera de `nucleo/api`: cerrada en agroya #478 |

**Hecho:**
- ya viven en `nucleo`: acceso, registro, onboarding, estado de la cuenta, verificación, preferencias de avisos y **chat** (agroya #467);
- fusionados en agroya #481: un solo cliente HTTP y la alarma a pantalla completa.

**Falta:**
1. **Mis datos (7 archivos):** `cliente/cuenta/{data,domain}/mis_datos_*` y `operador/cuenta/{data,domain}/mis_datos_*` siguen duplicados aunque hablan con el mismo endpoint, `/api/cuenta/mis-datos`. Hay que moverlos a `nucleo/cuenta`. También `operador/perfil/presentation/documentos_pantalla.dart`, que debería usar la pantalla común de verificación.
2. **Clases gemelas (22):**
   - `SolicitudDetallePantalla`, `PaginaSolicitudes`, `_MapaConLista`, `_Terreno`, `EstadoOferta`, `AutorOferta`, `PantallaDestino`, `_Cifra` (de la alarma) y `_FilaDato`;
   - y piezas internas: `_Cargando`, `_Contenido`, `_Cuerpo`, `_Datos`, `_Encabezado`, `_Formulario`, `_Pie`, `_Saludo`, `_Vista` y otras.
   
   La pantalla de detalle de la solicitud y la lista con mapa son las de más valor: las dos apps muestran lo mismo.
3. **Botón principal del catálogo: queda `BotonPrincipalMarketplace`** (decisión del dueño, noche del 2026-12-21). `BotonPrimarioCampo` se retira en la fase 8: sus usos pasan a `BotonPrincipalMarketplace` y se regeneran los goldens que cambien, en un PR propio.
4. **Al cerrar la fase 8:** activar `always_use_package_imports`. Hoy hay unos 466 archivos con imports relativos; conviene un PR solo con ese cambio, sin otros PR abiertos al mismo tiempo.

### Eje 3 — preferencias de las apps que el servidor usa para ofertas, solicitudes y avisos (ADR 0099)

**El servidor ya decide, desde datos guardados en el servidor:**

| Qué | Dónde | PR |
|---|---|---|
| Departamentos de trabajo y horario de silencio del operador | servidor | #631 y #632; app agroya #459 |
| Oleadas de avisos de solicitudes; «en visto» a las 24 h sin contar silencio ni Ocupado | servidor | #641 |
| Avisos por categoría, sin booleanos sueltos | servidor: `/api/preferencias/avisos` | #643; app agroya #468 |
| Tema de la app | servidor: `/api/preferencias/app`; el teléfono guarda solo una copia para arrancar sin red | #643 |
| Canales del aviso: sonido y vibración (web) | servidor: `/api/preferencias/app` (`canales.sonido`, `canales.vibracion`); `ArmarPush` los respeta al armar el push | #705 |
| Agrocom como preferencia en filtros y oleadas | servidor: `prv_proveedores.tipo = 'propio'` | ADR 0101 |

**Lo que sigue guardado solo en el teléfono** (`SharedPreferences`), revisado archivo por archivo:

| Qué | Archivo | ¿Debe ir al servidor? |
|---|---|---|
| Canales del aviso: sonido y vibración (`avisos_preferencias_canales`) | `nucleo/notificaciones/data/almacenes_locales.dart` | **Sí (decisión del dueño, noche del 2026-12-21). Web hecho en #705** (`/api/preferencias/app` y `ArmarPush` ya los respetan); falta la app: leerlos y escribirlos ahí, y el teléfono guarda solo una copia para arrancar sin red, como el tema |
| Avisos ya mostrados, para no repetirlos | `almacenes_locales.dart` | No: es un control local |
| Idioma y último flavor usado | `nucleo/preferencias/preferencias_store.dart` | No por ahora: hay un solo idioma |
| Capa del mapa (satélite o calles) | `nucleo/marketplace/ui/capa_mapa_campo.dart` | No: es de visualización |
| Onboarding visto, pregunta de notificaciones, datos del prerregistro y copia de los documentos legales | `nucleo/auth/*`, `cliente/solicitar/data/*` y `nucleo/legal/data/*` | No: son estado local o copia sin conexión |

**Falta:** llevar los canales del aviso (sonido y vibración) al servidor: en web, **hecho en #705** (`/api/preferencias/app` guarda `canales.sonido`/`canales.vibracion` y `ArmarPush` los respeta al armar el push, sin sonido ni `default_vibrate_timings` cuando están apagados); en la app, leerlos y escribirlos ahí en lugar de `SharedPreferences`. Ya no espera decisión. #710 hace que la alarma de nueva solicitud ignore el canal de la cuenta. El punto 4 del ADR 0099 (escala de la tasa) **está saltado por decisión del dueño**.

**Pendiente, fuera de la cuenta:** el canal mudo de Android para `sonido: false` con la app cerrada (el push nativo igual suena si el canal del sistema no está silenciado) — toca web (payload del push) y app (creación/migración del canal de notificación de Android).

### Transversal

- **Release a master:** lo publica el dueño. Después, correr `agroya:equipos-de-independientes` en beta.
- **Rama por defecto del repo web:** recomendado pasarla de master a develop (GitHub › Settings › General) para que ningún PR caiga en master por omisión. Lo decide el dueño.

## Incidente de master (2026-12-21, noche)

Dos agentes abrieron #693 y #694 sin `--base develop`. Como la rama por defecto del repo es master, se fusionaron ahí con el auto-merge.

- **Qué entró a master:** como sus ramas salían de develop, entró **todo develop** de ese momento (601 archivos desde v1.0.3).
- **Qué no pasó:** no hubo tag ni release. Producción y beta siguen en v1.0.3.
- **Reparación:** #698 llevó a develop los tres commits propios de esos dos PR. Fusionar develop en master se probó con `git merge-tree` y no da conflictos: el próximo release los alinea sin revertir nada.
- **Comprobación al retomar:** `git log --oneline origin/develop..origin/master --no-merges` debe listar solo f01ee04b, 207ff3f6 y 67cc5719, cuyos cambios ya están en develop por #698.

## Decisiones del dueño (noche del 2026-12-21)

1. **Botón principal del catálogo de la app:** queda `BotonPrincipalMarketplace`; `BotonPrimarioCampo` se retira en la fase 8 (Eje 2, punto 3).
2. **Canales del aviso (sonido y vibración):** pasan al servidor, en `/api/preferencias/app`, y el push los respeta (Eje 3).
3. **Bandeja de avisos:** el aviso `solicitud_republicada` **no** muestra el motivo de la rescisión (agroya #480).
4. **Verificación del registro por SMS o WhatsApp: descartada definitivamente** por sus trabas. El código por correo del ADR 0089 es el único canal. Se retiró de la documentación viva todo texto que presentaba el SMS o WhatsApp como camino vigente o futuro; los ADR 0046, 0071, 0079, 0081, 0082, 0086 y 0087 llevan al inicio la nota «Retirado», y el 0089 una nota que cierra su «revisable si aparece un proveedor de SMS barato». No queda código de envío por SMS ni WhatsApp: solo comentarios históricos (ver el PR).

## Decisiones del dueño (2026-12-21)

- **Tema de la app:** solo `claro` y `oscuro`; se guarda en el servidor (`/api/preferencias/app`).
- **Acento de las apps:** el ámbar `#F5A524` del botón principal, no el naranja `#FF6A00` del logo (que queda solo en logo, ícono y splash). Nunca como texto sobre fondo claro. El tono de `ambarTexto` se confirma con capturas (fase 6).
- **Estado de la cuenta en el cliente:** página completa en `nucleo`, raíz mientras falte algo, igual que en el operador.
- **Verificación de identidad:** un solo endpoint y una sola pantalla para las dos apps (ADR 0100).
- **Onboarding y «Retomar registro»:** en las dos apps, desde `nucleo`.
- **Reenvío a revisión:** el operador y el proveedor igual que el cliente: al completar sus documentos vuelven solos a revisión.
- **La cédula no vence** para ninguna cuenta: la plataforma no controla su vencimiento.
- **Toda cuenta de campo es operador, nunca «proveedor» de cara al usuario (ADR 0101):** documentos siempre bajo el sujeto `operador` (migrar lo existente es otro encargo), sin `categoria_habilitacion` ni licencia para nadie (otro encargo, toca el contrato), `prv_proveedores` del independiente como registro técnico interno y su equipo (él + su dron) armado solo por el sistema. `tercero` y `propio`: resuelto en la tarde (ver abajo).
- **Beta tiene solo datos demo:** no hay datos sensibles ni críticos que preservar.
- **Forma de trabajo:** el coordinador reparte el trabajo entre agentes en segundo plano, cada uno en su git worktree desde `origin/develop`, y vigila que ninguno se quede esperando; revisa cada PR en GitHub antes de darlo por bueno.

## Decisiones del dueño (tarde del 2026-12-21)

Cambios de rumbo que no estaban previstos en la mañana, con su estado verificado en el código de `origin/develop` de los dos repos.

| Decisión | Estado |
|---|---|
| **Toda cuenta de campo es operador**: ya no existe el proveedor visible (ADR 0101) | ✅ ADR 0101 aceptado en #668 y cerrado con #677, #679, #681, #686 y #690 |
| **«Categoría de habilitación» y «Licencia» se eliminan de todo el sistema, base incluida**, con respaldo en `respaldo_prv_operadores_licencias` (enmienda el punto 2 del ADR 0101 y el punto 6 de los ADR 0053 y 0054) | ✅ App: agroya #470 (lo que queda de «licencia» en la app es `licencia_conducir`, un tipo de documento de identidad, y la licencia del mapa). Web: #672 |
| **El equipo operador + dron lo arma el sistema solo** | ✅ #668 (`GarantizaEquipoDeIndependiente` al registrar y al aprobar el dron), #673 (el alta demo ya no lo arma a mano) y #671 (prueba del alta manual). Comando `agroya:equipos-de-independientes [--simular]` en develop: **falta correrlo en beta** después del próximo despliegue |
| **Los documentos se guardan siempre como sujeto `operador`** | ✅ #679 migra los existentes. La app operador usa `/api/verificacion` (agroya #474). Las rutas `/api/proveedores/documentos*` quedan obsoletas (#692) hasta que suba la versión mínima |
| **La pestaña de inicio del operador se llama «Solicitudes»** y Ofertas muestra «Disponibles» | ✅ agroya #471 y #469 |
| **Ficha del independiente sin lado proveedor** | ✅ #669 (sin el campo «Proveedor» que repetía su nombre, documentos contados una vez por tipo, acciones en una fila) |
| **Tope de 30 minutos por agente** | ✅ Regla de la orquestación (ver «Lecciones»): pasado ese tiempo se revisa su rama y su PR, se detiene y se reemplaza por un encargo acotado |
| **Nunca un PR en borrador**: todo o nada | ✅ agroya #463 pasado a listo; la regla sale del skill `flujo-git-pr`, de `CONTRIBUTING.md` y de `bin/ciclo` en agroya-web #675 y agroya #473 |
| **Manda la cuenta de operador: empresas (`tercero`) y Agrocom (`propio`) también son operadores individuales.** Que diga Agrocom solo sirve en el servidor como preferencia en los filtros y oleadas de solicitudes | ✅ #677 (equipo automático sin mirar el tipo), #681 (la cuenta operador es la unidad), #686 (sin empresas multioperador: `POST /api/proveedores/operadores` responde 410) y #690 (empresa opcional en el alta del panel y pasos del dron para todo operador) |

## ADR 0099 — sincronía web ↔ apps (agroya-web)

| Punto | Qué | Estado |
|---|---|---|
| 1 | Versión mínima y recomendada de las apps, 426 bajo la mínima | ✅ #630 |
| 2 | Departamentos de trabajo y silencio decididos por el servidor | ✅ #631, #632; app ✅ agroya #459 |
| 3 | Oleadas de avisos medidas; «en visto» a las 24 h sin contar silencio ni Ocupado | ✅ #641 |
| 4 | Escala de la tasa | ⏭️ Saltado por decisión del dueño |
| 5 | Notificaciones unificadas (sin categorías booleanas) y `/api/preferencias/app` | ✅ #643; app ✅ agroya #468 (fase 5 del ADR 0060) |
| 6 | Eliminar la cuenta con «Rescindir todos mis trabajos» | ✅ Web: #682 (`pendientes` con acción, vista previa y baja masiva atómica) y #694 (aviso `solicitud_republicada`). App: agroya #476 (pendientes y baja masiva). El aviso dedicado en la app está en curso |
| 7 | Documentos legales editables y aceptación previa común | ✅ Web: #683 (versionado), #693 (contenido completo, y `/soporte` y `/eliminar-cuenta` leen de la base), #695 (editor por secciones) y #691 (permisos del administrador en una base nueva). App: agroya #477 (documentos desde `/api/legal/documentos`, con texto guardado sin conexión) |

Otros: #642 sube `mtdowling/jmespath.php` a 2.11.0 (GHSA-c9fr-hwjh-j52m bloqueaba CI).

## ADR 0096 — reorganización del panel (agroya-web)

| Fase | Qué | Estado |
|---|---|---|
| F1 | Menú y rutas con 301 | ✅ #622 |
| F2a | Módulo `Verificacion` (con Cambios de datos) | ✅ #636 — los documentos siguen en `Proveedores`; se mueven en la F-A del ADR 0100 |
| F2b | Bandeja de fotos de drones en Verificación | ✅ #645 |
| F3 | Atención: filtro Cliente / Operador en Soporte, Reclamos y Reportes del chat | ✅ #644 (avisos del punto 7 ya en #624) |
| F4 | Permisos `verificacion.documento.*` y `verificacion.foto_dron.{ver,revisar}`; migración que copia antes de dar de baja | ✅ #649 (probada en MariaDB con un rol parcial) |
| F5 | Ficha única de Operadores; «Proveedores» sale del menú con 301 | ✅ #647 — `index` y `show` de Proveedores quedan como 301 con su nombre de ruta; el alta de proveedor (`create`) sigue viva como «Registrar proveedor», con botón en la cola de Operadores |
| F6 | Secciones de la ficha de cuenta (sesiones con cierre auditado, notificaciones y disponibilidad, términos, eliminación), montadas en Clientes | ✅ #648 (permiso `seguridad.sesion.cerrar` por migración) — montada también en Operadores en #656 (los componentes pasaron a `resources/views/components/organisms/cuentas/`) |
| F7 | Cuentas › Propiedades | ✅ #657 (permiso `solicitudes.propiedad.ver`; listado con filtros y ficha de solo lectura con fotos) |
| F8 | Empresa opcional en el registro (contrato antes que las apps) | ✅ API y contrato en #653: columna `empresa` nullable en `sol_clientes` y `prv_proveedores` (distinta de `razon_social`, que es el nombre para mostrar), aceptada en el registro por celular de las dos apps y devuelta en `/clientes/mi`, `/proveedores/mi` y `GET /api/cuenta/mis-datos`. Panel en #661: se muestra en las fichas de Clientes y Operadores y se busca por ella en las dos colas. Edición desde `GET/PATCH /api/cuenta/mis-datos` en #666. Apps: campo en el registro (agroya #466) y editable en Mis datos (agroya #472). Cerrada |

## ADR 0100 — un solo endpoint de verificación (agroya-web)

Aceptado en #646. Familia única `/api/verificacion` (`GET`, `POST /documentos`, `DELETE /documentos/{id}`) del módulo `Verificacion` para las tres cuentas; las rutas `/api/proveedores/documentos*` quedan como adaptadores obsoletos hasta que la versión mínima permita retirarlas. Cierra la brecha de frescura de la selfie del proveedor y del operador (ADR 0046, punto 14).

| Fase | Qué | Estado |
|---|---|---|
| F-A | Mover documentos a `Verificacion` sin cambiar comportamiento | ✅ #660 (conserva `SujetosEquivalentes` del #658 como contrato `SujetosEquivalentesDeProveedor`; `RevisarDocumento` y `EliminarDocumento` ya no miran el `vence_en` guardado) |
| F-B | `prv_documentos` → `ver_documentos` | ✅ #664: índices, FK y CHECK renombrados con el prefijo `ver_documentos_`; `down()` simétrico e idempotente; el CI pasó `esquema-mariadb` contra MariaDB real. Pendiente: `docs/especificacion/marketplace.md:100` todavía nombra `prv_documentos` (se corrige en la F-C) |
| F-C | Rutas nuevas y permiso `proveedores.documento.cargar` también para el cliente | ✅ #667 |
| F-D | Adaptadores obsoletos del proveedor | ✅ marcados `deprecated` en `docs/api/openapi.yaml` y en el código; responden con `Deprecation`/`Link` hacia `/api/verificacion` (middleware `ruta.obsoleta`). No se retiran: eso espera la versión mínima (punto 18, fase F-F) |
| F-E | Evento `DocumentosDeSujetoActualizados` y reenvío automático para toda cuenta | ✅ `Verificacion` lo emite al terminar una subida (no para el dron); `Solicitudes` y `Proveedores` lo escuchan y reenvían a revisión solo si el sujeto está rechazado y ya no le falta nada (misma regla de antes, ahora por evento) |
| F-F | La app operador usa `/api/verificacion`; retiro de rutas viejas con la versión mínima | 🟡 La app ya la usa: agroya #474. El retiro de las rutas viejas espera la versión mínima |
| F-G | La cédula y la selfie no vencen (`TipoDocumento::vence()`), columna «Vence» fuera del panel | ✅ #650 |

## ADR 0060 de `agroya` — flujos compartidos en `nucleo` y ámbar como acento

Aceptado en agroya #460. Prueba de vigilancia `test/arquitectura/flujos_compartidos_test.dart` con listas de deuda que solo pueden bajar; cada fase borra las entradas que paga.

| Fase | Qué | Estado |
|---|---|---|
| 0 | Vigilancia y deudas congeladas (45 clases gemelas, 25 flujos en apps, 1 puerta HTTP extra, 6 usos de `ColoresCampo`) | ✅ agroya #461 |
| 1a | Un `LienzoAcceso(rol)` y un dominio del registro en `nucleo` | ✅ agroya #462 (−12 deudas) |
| 1b | `AccesoRepositorio`, `PuertaAcceso` y `ArranqueCubit` comunes; onboarding en `nucleo` también para el operador; arreglar los 4 goldens del onboarding que fallan en develop | ✅ agroya #464 (goldens del onboarding regenerados: los rompió #452 al cambiar los textos de la portada) |
| 1c | Registro único y «Retomar registro» en las dos apps, con el campo `empresa` opcional | ✅ agroya #466: registro único (`RegistroCubit`/`RegistroPantalla` en `nucleo/auth/registro`), «Retomar registro» en las dos apps, aceptación legal en el primer paso y campo `empresa` opcional («Razón social (opcional)» en cliente, «Empresa (opcional)» en operador). Bajaron 4 deudas de flujos en apps más `_Cabecera`. Texto cambiado: `entradaCelularCuentaAjena` («Este correo no tiene una cuenta en esta app.») |
| 2 | Estado de la cuenta como página completa en las dos apps | ✅ agroya #465 |
| 3 | Verificación única (incluye pasar la app operador a `/api/verificacion` con sujeto `operador`) | ✅ agroya #474 |
| 4 | Mis datos y una sola puerta HTTP | 🟡 Mis datos ✅ agroya #472. Los pasos del dron ✅ web #680 y #690. La «una sola puerta HTTP» está en agroya #478 (deuda `_deudaPuertasHttp` de 1 a 0, con la suite completa en verde): espera agroya #479 |
| 5 | Preferencias de avisos (y PR gemelo del punto 5 del ADR 0099) | ✅ agroya #468 (`/api/preferencias/app`) |
| 6 | Paleta: `ambarTexto`, ámbar en los cinco usos, fuera `naranjaMarca` y `ColoresCampo` sueltos | ✅ agroya #463, con los tonos confirmados por el dueño: `#8A5A00` (claro cliente), `#6B4600` (claro operador) y `#FFC547` (oscuro) |
| 7 | Chat compartido | ✅ agroya #467 |
| 8 | Un catálogo de componentes y alarma compartida | En curso |

## Arreglos fuera de fase

- **#658 — documentos del operador independiente (2026-12-21).** La app sube la selfie y la cédula con el sujeto `proveedor`, y la ficha única de Operadores (F5) aprobaba por el sujeto `operador`, sin documentos: «Aprobar» fallaba siempre con documentos incompletos. `SujetosEquivalentes` hace que, para un independiente, los documentos de cualquiera de sus dos sujetos cuenten para la persona en aprobación, ficha, reenvío, app y equipos. Sin cambio de contrato.
- **#663 — aprobación única del independiente (ADR 0096, punto 2).** Una sola acción aprueba al proveedor y a su operador, con las dos filas bloqueadas y un solo aviso. `GET /api/proveedores/mi` devuelve `categoria_habilitacion` (nullable) en las dos ramas. El alta demo (`AltaDeCuentasDemo::operadorAprobado`) aprueba con una sola llamada.
- **#668 — equipo automático del independiente (ADR 0101).** Un independiente aprobado, con su dron aprobado, no recibía solicitudes porque nada armaba su fila en `flo_equipos`. `GarantizaEquipoDeIndependiente` lo arma de forma idempotente al registrar el dron (`RegistrarDron`) y al aprobarlo (`ResolverAprobacionDron`); `CrearEquipo::ejecutarParaProveedor()` expone la misma regla con el proveedor ya resuelto. Comando de reparación `agroya:equipos-de-independientes [--simular]` para los datos existentes. El resto del ADR (documentos siempre como `operador`, sin licencia ni categoría de habilitación) queda escrito para otro encargo.
- **#666 — mis-datos (web).** `GET /api/cuenta/mis-datos` devuelve `siguiente_paso` y `documentos_por_subir`, y la `empresa` se edita desde ahí. La app lo consume en agroya #472.
- **#669 — ficha del independiente sin lado proveedor.** Ver «Decisiones del dueño (tarde)».
- **#671 — `AltaManualPanelTest` migra `flo_equipos`**, que el equipo automático ahora escribe al aprobar.
- **#673 — el alta demo deja de armar el equipo a mano.** Chocaba con el equipo automático (`integranteEnOtroEquipo`) y hacía fallar con rollback `agroya:demo` y `agroya:cuentas-demo`. Lo rompió #668 sin que ningún PR lo viera: esas pruebas de consola solo corren en la suite completa (ver «Lecciones»).
- **App:** agroya #469 (Ofertas muestra «Disponibles»), #470 (fuera licencia y categoría), #471 (inicio del operador se llama «Solicitudes»).

## Fusionado el 2026-12-21 (desde las 09:00 de Bolivia)

**agroya-web (29 PR):** #641, #642, #643, #644, #645, #646, #647, #648, #649, #650, #652, #653, #654, #655, #656, #657, #658, #659, #660, #661, #662, #663, #664, #665, #666, #668, #669, #671, #673. Todos con `laravel-tests` en verde. La suite completa (3/3 fragmentos) corrió y pasó en #641, #642, #653, #660 y #664; el resto pasó por el selector de impacto (`laravel-tests-afectados`).

**agroya (13 PR):** #459, #460, #461, #462, #464, #465, #466, #467, #468, #469, #470, #471, #472. Todos con `flutter-tests` en verde. La suite completa corrió y pasó en #461, #464, #466 y #467. El rojo de `merge-when-green` en varios es una corrida cancelada y no cuenta.

## Fusionado el 2026-12-21, tarde y noche

**agroya-web:**
- #667, #672 y #674 a #686;
- #687 y #688: parches del desborde al subir documentos que no se probaron, reemplazados por #689;
- #689: arreglo de raíz, en el armazón, reproducido con capturas de antes y después;
- #690 a #695.

**agroya:** #463, #473, #474, #475, #476 y #477.

## Fusionado al cierre del 2026-12-21

- **web:** #697 (`reenviar` responde éxito si la cuenta ya volvió sola a revisión) y #698 (rescate de #693 y #694 a develop).
- **app:**
  - #478: una sola puerta HTTP; con eso la fase 4 queda cerrada;
  - #479: import sin uso que rompía el análisis de develop;
  - #481: la alarma compartida, una parte de la fase 8.

**Abierto:** agroya #480, el aviso dedicado «Volvimos a publicar tu solicitud».
- Abre la solicitud nueva.
- En la bandeja ya no muestra el motivo de la rescisión que manda el servidor. Si el dueño lo quiere, se agrega.

## Fusionado la noche del 21 al 22 de diciembre (segunda tanda)

**agroya-web:**
- #700: registra las decisiones del dueño de la noche del 21/12 y retira el SMS y WhatsApp de la documentación viva;
- #701: permite aprobar sin documentos al operador que la oficina dio de alta, como al cliente;
- #702: repara `bin/generar-ejemplos` — cuentas por correo verificado en vez de `/api/auth/token` (ver Eje 1, punto 4: el script quedó andando, pero los ejemplos todavía no se regeneraron);
- #703: destaca la propiedad y su ubicación en la ficha de solicitud del panel y busca por propiedad;
- #704: extiende la equivalencia proveedor-operador a `tercero` y `propio` con titular-operador (ver Eje 1, punto 1: no cierra el caso del titular que no opera, que sigue bloqueado);
- #705: lleva los canales del aviso (sonido y vibración) al servidor en `/api/preferencias/app`;
- #706: agrega disposición de los lotes a la solicitud de servicio;
- #708: permite operar al operador verificado por la oficina sin documentos (ADR 0062, enmienda 2026-12-21; ver también la nota sobre persistencia de la marca en `docs/decisiones/0062-*`);
- #709: muestra la disposición de los lotes como campo de la ficha y la cubre con pruebas;
- #710: hace que la alarma de nueva solicitud ignore el canal de la cuenta.

**agroya:**
- #482: lleva «Mis datos» a `nucleo/cuenta` con un solo repositorio (ADR 0060, fase 4);
- #483: borra la `DocumentosPantalla` de demo del perfil del operador (ADR 0060, fase 3);
- #484: extrae a `nucleo` las piezas comunes del detalle de solicitud (ADR 0060);
- #485: pinta en rojo de ubicación el punto de la solicitud y anota las piezas del detalle en el catálogo;
- #487: decodifica la foto del encabezado antes del golden de la entrada del operador;
- #488: filtros rápidos en Solicitudes (urgente, hectáreas, cultivo) y «Mapa» pasa a «Solicitudes».

**Sigue abierto:** agroya-web #711 (lógica del mercado — otro PR, no tocar desde acá).

## Lecciones de la orquestación

- Revisar cada PR en GitHub (diff, CI) antes de darlo por bueno: dos agentes de tipo `frontend` reportaron como terminados PR con pruebas que nunca corrieron (F3 #644, F6 #648). Los de tipo `backend` entregaron con evidencia.
- Pedir en cada encargo la evidencia real (línea final de Pest, `gh pr checks`, estado del PR) y un límite a las esperas de CI.
- Vigilar a los agentes en curso; el que lleva más de 15 minutos sin avanzar se detiene y se reemplaza por uno con un encargo acotado. Tope duro (dueño, tarde del 2026-12-21): ningún agente pasa de 30 minutos; los encargos se dimensionan para caber en ese tiempo.
- El selector de impacto no elige `tests/Feature/Consola/*` (demo y limpieza de la base): un cambio de dominio que rompe el alta demo pasa en verde hasta la próxima suite completa (#668 → #673). Al tocar algo que el demo usa, correr esas pruebas a mano o poner la etiqueta `full-ci`.
- El vigilante mide el último movimiento de una rama por su reflog (`git log -g --format=%gd --date=unix`), no por la fecha del commit: una rama recién creada desde develop hereda la fecha del último commit de develop y parecería parada.
- Un agente sin Bash no puede crear ramas: no se le encarga escribir en el repo.
- **Un reporte de agente no prueba nada.** El 21 de noche dos agentes dieron por «completamente funcional» el editor legal:
  - uno con colores hardcodeados y que perdía campos al guardar;
  - el otro con la página en 500 (componente `atoms.text-input` inexistente), y su «captura» era la página de error.
  
  Lo visual se da por bueno solo si se reproduce en el navegador y se ve en las capturas.
- **Las pruebas de ida y vuelta destapan pérdidas de datos.** Guardar sin cambios cada documento sembrado encontró que el editor perdía el `enlace` de las preguntas frecuentes (#695).
- **Un permiso nuevo del panel debe ir también al catálogo de `SeguridadSeeder`.** La migración solo lo asigna si los roles ya existen, y en una base nueva el administrador recibía 403 (#691). La compuerta `PermisosDeMigracionesEnCatalogoTest` lo vigila.
- **Todo `gh pr create` lleva `--base develop`.** La rama por defecto del repo web es master: un agente que lo omite fusiona en master (ver «Incidente de master»). Hay que pedirlo en cada encargo.
- **El porcentaje por fases engaña:** una fase puede quedar cerrada con su deuda a medio pagar. El avance real se mide con las listas de deuda y los CHECK de la base («Lo que falta por eje»).
- **Un PR en verde puede dejar develop roto para el siguiente.** #463 dejó un import sin uso en un archivo que no tocaba (agroya #479). Si el análisis estático falla en un archivo que el PR no toca, el arreglo va en un PR aparte, no dentro del PR afectado.
- **Para reproducir un error del panel, `bin/demo` con un nombre y un puerto propios.**
  - `vendor` se copia y se regenera el autoload: enlazado con symlink carga el código de otro checkout.
  - El panel obliga a cambiar la contraseña de `admin` la primera vez.
- Fallas locales del entorno que no son del cambio: claves de idioma devueltas en lugar del texto, `TypeError` en `FormRequest::attributes()`, tabla `jobs` ausente.
