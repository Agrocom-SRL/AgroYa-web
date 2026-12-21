# Avance de la migración: panel por ADR 0096, sincronía web ↔ apps y arquitectura compartida de las apps

Bitácora viva de la migración que el dueño marcó como crucial: el panel se reorganiza (ADR 0096) y muestra todo lo que las apps tienen; las apps (`agroya`, cliente y operador) comparten sus flujos en `nucleo` (ADR 0060 de `agroya`); web y apps se sincronizan (ADR 0099) y la verificación de identidad usa un solo endpoint (ADR 0100). Cada PR que avance una fase actualiza este archivo; es la memoria del trabajo cuando se condensan las conversaciones. El estado de la API está en [`estado-api.md`](estado-api.md).

Última actualización: 2026-12-21, tarde (corte 19:00 UTC, revisado contra `git` y `gh`).

## Avance medido (corte 2026-12-21, tarde)

La migración arrancó el jueves 2026-12-17 con el plan del panel (#612) y el ADR 0096 (#620, viernes 18). Sábado y domingo no hubo trabajo. Se cuentan entregas cerradas por fase (✅ = 1, 🟡 con parte fusionada = ½), no PR.

| Frente | Hecho | Total | % |
|---|---|---|---|
| ADR 0096 — panel (F1, F2a, F2b, F3 a F8) | 9 | 9 | 100 % |
| ADR 0060 de `agroya` — flujos compartidos (0, 1a, 1b, 1c, 2 a 8) | 7,5 | 11 | 68 % |
| ADR 0099 — sincronía web ↔ apps (orden de entrega 1 a 7) | 4 | 7 | 57 % |
| ADR 0101 — toda cuenta es operador (ADR y equipo, ficha, licencia y categoría, documentos como `operador`, `tercero` y `propio`) | 2,5 | 5 | 50 % |
| ADR 0100 — verificación única (F-A a F-G) | 3 | 7 | 43 % |
| **Total** | **26** | **39** | **≈ 67 %** |

PR de la migración fusionados: unos 41 en agroya-web (12 el jueves y viernes, 29 el lunes) y 15 en agroya (2 y 13). Falta también el release a master: beta sigue en v1.0.3 sin nada de esto.

Lo que queda, por tamaño:
- **Chico, ya encaminado:** #667 (F-C), #672 (licencia y categoría), agroya #463 (fase 6), `tercero` y `propio`.
- **Mediano:** documentos `proveedor` → `operador` con la app en `/api/verificacion` (F-D, F-E, F-F y fase 3 de la app), «una sola puerta HTTP» (fase 4), fase 8 de la app.
- **Grande y sin empezar:** puntos 6 (eliminar la cuenta) y 7 (legales editables) del ADR 0099, que tocan API, las dos apps y el panel.
- **Bloqueado por decisión:** punto 4 del ADR 0099 (escala de la tasa) y tonos de `ambarTexto`.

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
| **Toda cuenta de campo es operador**: ya no existe el proveedor visible (ADR 0101) | ✅ ADR 0101 aceptado en #668. Queda por cerrar lo que depende de las decisiones de abajo (documentos, `tercero` y `propio`) |
| **«Categoría de habilitación» y «Licencia» se eliminan de todo el sistema, base incluida**, con respaldo en `respaldo_prv_operadores_licencias` (enmienda el punto 2 del ADR 0101 y el punto 6 de los ADR 0053 y 0054) | 🟡 App: ✅ agroya #470 (lo que queda de «licencia» en la app es `licencia_conducir`, un tipo de documento de identidad, y la licencia del mapa). Web: 🔴 **#672 abierto y sin fusionar**: tiene conflictos con develop, Pint marca `tests/Unit/Proveedores/VistaDelOperadorTest.php` y le fallan las pruebas de consola del demo (ver «Abierto»). En develop siguen 12 archivos con `categoria_habilitacion` y no existe la tabla de respaldo |
| **El equipo operador + dron lo arma el sistema solo** | ✅ #668 (`GarantizaEquipoDeIndependiente` al registrar y al aprobar el dron), #673 (el alta demo ya no lo arma a mano) y #671 (prueba del alta manual). Comando `agroya:equipos-de-independientes [--simular]` en develop: **falta correrlo en beta** después del próximo despliegue |
| **Los documentos se guardan siempre como sujeto `operador`** | 🔴 Sin aplicar. `/api/proveedores/documentos` sigue aceptando `sujeto_tipo=proveedor` y la app operador lo envía así (`lib/operador/cuenta/data/cuenta_proveedor_red.dart` y `versiones_documentos_red.dart`). Hoy los dos sujetos cuentan como uno gracias a `SujetosEquivalentes` (#658, #669). Falta la migración `proveedor` → `operador` de los existentes y cambiar la ruta vieja en la app (fase 3 del ADR 0060 / F-F del ADR 0100) |
| **La pestaña de inicio del operador se llama «Solicitudes»** y Ofertas muestra «Disponibles» | ✅ agroya #471 y #469 |
| **Ficha del independiente sin lado proveedor** | ✅ #669 (sin el campo «Proveedor» que repetía su nombre, documentos contados una vez por tipo, acciones en una fila) |
| **Tope de 30 minutos por agente** | ✅ Regla de la orquestación (ver «Lecciones»): pasado ese tiempo se revisa su rama y su PR, se detiene y se reemplaza por un encargo acotado |
| **Nunca un PR en borrador**: todo o nada | ✅ agroya #463 pasado a listo; la regla sale del skill `flujo-git-pr`, de `CONTRIBUTING.md` y de `bin/ciclo` en agroya-web #675 y agroya #473 |
| **Manda la cuenta de operador: empresas (`tercero`) y Agrocom (`propio`) también son operadores individuales.** Que diga Agrocom solo sirve en el servidor como preferencia en los filtros y oleadas de solicitudes | 🟡 En curso (rama `feature/operador-sin-tipo`): el equipo automático y lo demás que hoy exige `tipo = independiente` pasa a valer para toda cuenta operador, con enmienda al ADR 0101 |

## ADR 0099 — sincronía web ↔ apps (agroya-web)

| Punto | Qué | Estado |
|---|---|---|
| 1 | Versión mínima y recomendada de las apps, 426 bajo la mínima | ✅ #630 |
| 2 | Departamentos de trabajo y silencio decididos por el servidor | ✅ #631, #632; app ✅ agroya #459 |
| 3 | Oleadas de avisos medidas; «en visto» a las 24 h sin contar silencio ni Ocupado | ✅ #641 |
| 4 | Escala de la tasa | ⏸️ espera decisión del dueño |
| 5 | Notificaciones unificadas (sin categorías booleanas) y `/api/preferencias/app` | ✅ #643; app ✅ agroya #468 (fase 5 del ADR 0060) |
| 6 | Eliminar la cuenta con «Dar de baja todos mis trabajos» | Pendiente (sin empezar) |
| 7 | Documentos legales editables y aceptación previa común | Pendiente (sin empezar) |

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
| F-C | Rutas nuevas y permiso `proveedores.documento.cargar` también para el cliente | 🔴 #667 abierto: `laravel-tests` en rojo por las pruebas de consola del demo (`DemoCommandTest`, `CuentasDemoCommandTest`, `LimpiarBaseCommandTest`), que rompió #668 en develop y arregló #673 después de la corrida. Hay que actualizar la rama y volver a correr el CI |
| F-D | Adaptadores obsoletos del proveedor | ✅ marcados `deprecated` en `docs/api/openapi.yaml` y en el código; responden con `Deprecation`/`Link` hacia `/api/verificacion` (middleware `ruta.obsoleta`). No se retiran: eso espera la versión mínima (punto 18, fase F-F) |
| F-E | Evento `DocumentosDeSujetoActualizados` y reenvío automático para toda cuenta | ✅ `Verificacion` lo emite al terminar una subida (no para el dron); `Solicitudes` y `Proveedores` lo escuchan y reenvían a revisión solo si el sujeto está rechazado y ya no le falta nada (misma regla de antes, ahora por evento) |
| F-F | La app operador usa `/api/verificacion`; retiro de rutas viejas con la versión mínima | Pendiente (fase 3 del ADR 0060) |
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
| 3 | Verificación única (incluye pasar la app operador a `/api/verificacion` con sujeto `operador`) | Pendiente (espera F-C del ADR 0100, #667) |
| 4 | Mis datos y una sola puerta HTTP | 🟡 Mis datos ✅ agroya #472 (`siguiente_paso`, `documentos_por_subir`, `empresa` editable, contra web #666). Falta la «una sola puerta HTTP» y los pasos del dron en `siguiente_paso` |
| 5 | Preferencias de avisos (y PR gemelo del punto 5 del ADR 0099) | ✅ agroya #468 (`/api/preferencias/app`) |
| 6 | Paleta: `ambarTexto`, ámbar en los cinco usos, fuera `naranjaMarca` y `ColoresCampo` sueltos | 🟡 agroya #463 en borrador con CI en verde; `ambarTexto` `#8A5A00` (claro cliente), `#6B4600` (claro operador), `#FFC547` (oscuro); espera que el dueño confirme el tono con las capturas de `docs/diseno/capturas/ambar/` |
| 7 | Chat compartido | ✅ agroya #467 |
| 8 | Un catálogo de componentes y alarma compartida | Pendiente |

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

## Abierto o en rojo (corte de la tarde)

| PR | Borrador | Qué falla | De quién es la falla |
|---|---|---|---|
| web #672 — retira categoría y licencia | No | Conflictos con develop; Pint en `tests/Unit/Proveedores/VistaDelOperadorTest.php`; pruebas de consola del demo | Pint y conflictos: del PR. Consola: de develop antes de #673 |
| web #667 — F-C, `/api/verificacion` | No | `laravel-tests` y fragmentos 2/3 y 3/3: `DemoCommandTest`, `CuentasDemoCommandTest`, `LimpiarBaseCommandTest` | De develop (#668), arreglado en #673 después de la corrida; falta actualizar la rama |
| agroya #463 — ámbar como acento (fase 6) | Sí | CI en verde | Espera que el dueño confirme los tonos de `ambarTexto` |

master (beta, v1.0.3) no tiene nada de lo de hoy. La corrida programada de Seguridad sobre master falla por el aviso de `jmespath.php`, que develop ya resolvió en #642: solo un release lo lleva a master.

## Pendientes y decisiones abiertas del dueño

- ADR 0099, punto 4: escala de la tasa.
- Tonos de `ambarTexto` (agroya #463).
- Clientes «más tolerantes»: cuánto más tolerante ser al aprobar clientes sin documentos (hoy se puede con el motivo de la oficina).
- Pasos del dron en el `siguiente_paso` de mis-datos.
- Migración de documentos `proveedor` → `operador` y cambio de la ruta vieja de la app.
- Fusionar #672 (resolver conflictos y Pint) y #667 (actualizar la rama).
- F-D y F-E del ADR 0100.
- Fase 3, la «una sola puerta HTTP» de la fase 4 y la fase 8 del ADR 0060 de la app.
- Un release a master para que beta (hoy v1.0.3) reciba todo esto; después, correr `agroya:equipos-de-independientes` en beta.

## Lecciones de la orquestación

- Revisar cada PR en GitHub (diff, CI) antes de darlo por bueno: dos agentes de tipo `frontend` reportaron como terminados PR con pruebas que nunca corrieron (F3 #644, F6 #648). Los de tipo `backend` entregaron con evidencia.
- Pedir en cada encargo la evidencia real (línea final de Pest, `gh pr checks`, estado del PR) y un límite a las esperas de CI.
- Vigilar a los agentes en curso; el que lleva más de 15 minutos sin avanzar se detiene y se reemplaza por uno con un encargo acotado. Tope duro (dueño, tarde del 2026-12-21): ningún agente pasa de 30 minutos; los encargos se dimensionan para caber en ese tiempo.
- El selector de impacto no elige `tests/Feature/Consola/*` (demo y limpieza de la base): un cambio de dominio que rompe el alta demo pasa en verde hasta la próxima suite completa (#668 → #673). Al tocar algo que el demo usa, correr esas pruebas a mano o poner la etiqueta `full-ci`.
- El vigilante mide el último movimiento de una rama por su reflog (`git log -g --format=%gd --date=unix`), no por la fecha del commit: una rama recién creada desde develop hereda la fecha del último commit de develop y parecería parada.
- Un agente sin Bash no puede crear ramas: no se le encarga escribir en el repo.
- Fallas locales del entorno que no son del cambio: claves de idioma devueltas en lugar del texto, `TypeError` en `FormRequest::attributes()`, tabla `jobs` ausente.
