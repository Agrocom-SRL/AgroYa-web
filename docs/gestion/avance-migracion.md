# Avance de la migración: panel por ADR 0096, sincronía web ↔ apps y arquitectura compartida de las apps

Bitácora viva de la migración que el dueño marcó como crucial: el panel se reorganiza (ADR 0096) y muestra todo lo que las apps tienen; las apps (`agroya`, cliente y operador) comparten sus flujos en `nucleo` (ADR 0060 de `agroya`); web y apps se sincronizan (ADR 0099) y la verificación de identidad usa un solo endpoint (ADR 0100). Cada PR que avance una fase actualiza este archivo; es la memoria del trabajo cuando se condensan las conversaciones. El estado de la API está en [`estado-api.md`](estado-api.md).

Última actualización: 2026-12-21.

## Decisiones del dueño (2026-12-21)

- **Tema de la app:** solo `claro` y `oscuro`; se guarda en el servidor (`/api/preferencias/app`).
- **Acento de las apps:** el ámbar `#F5A524` del botón principal, no el naranja `#FF6A00` del logo (que queda solo en logo, ícono y splash). Nunca como texto sobre fondo claro. El tono de `ambarTexto` se confirma con capturas (fase 6).
- **Estado de la cuenta en el cliente:** página completa en `nucleo`, raíz mientras falte algo, igual que en el operador.
- **Verificación de identidad:** un solo endpoint y una sola pantalla para las dos apps (ADR 0100).
- **Onboarding y «Retomar registro»:** en las dos apps, desde `nucleo`.
- **Reenvío a revisión:** el operador y el proveedor igual que el cliente: al completar sus documentos vuelven solos a revisión.
- **La cédula no vence** para ninguna cuenta: la plataforma no controla su vencimiento.
- **Toda cuenta de campo es operador, nunca «proveedor» de cara al usuario (ADR 0101):** documentos siempre bajo el sujeto `operador` (migrar lo existente es otro encargo), sin `categoria_habilitacion` ni licencia para nadie (otro encargo, toca el contrato), `prv_proveedores` del independiente como registro técnico interno y su equipo (él + su dron) armado solo por el sistema. `tercero` y `propio` quedan pendientes de confirmar.
- **Beta tiene solo datos demo:** no hay datos sensibles ni críticos que preservar.
- **Forma de trabajo:** el coordinador reparte el trabajo entre agentes en segundo plano, cada uno en su git worktree desde `origin/develop`, y vigila que ninguno se quede esperando; revisa cada PR en GitHub antes de darlo por bueno.

## ADR 0099 — sincronía web ↔ apps (agroya-web)

| Punto | Qué | Estado |
|---|---|---|
| 1 | Versión mínima y recomendada de las apps, 426 bajo la mínima | ✅ #630 |
| 2 | Departamentos de trabajo y silencio decididos por el servidor | ✅ #631, #632 (app: PR #459 abierto) |
| 3 | Oleadas de avisos medidas; «en visto» a las 24 h sin contar silencio ni Ocupado | ✅ #641 |
| 4 | Escala de la tasa | ⏸️ espera decisión del dueño |
| 5 | Notificaciones unificadas (sin categorías booleanas) y `/api/preferencias/app` | ✅ #643 (app: PR gemelo pendiente, entra en la fase 5 del ADR 0060) |
| 6, 7 | — | Pendientes |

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
| F8 | Empresa opcional en el registro (contrato antes que las apps) | ✅ API y contrato en #653: columna `empresa` nullable en `sol_clientes` y `prv_proveedores` (distinta de `razon_social`, que es el nombre para mostrar), aceptada en el registro por celular de las dos apps y devuelta en `/clientes/mi`, `/proveedores/mi` y `GET /api/cuenta/mis-datos`. Panel en #661: se muestra en las fichas de Clientes y Operadores y se busca por ella en las dos colas. Pendiente: (necesita un contrato de escritura de Seguridad hacia Solicitudes y Proveedores), mostrarla y filtrar por ella en las fichas del panel, y el campo en las apps |

## ADR 0100 — un solo endpoint de verificación (agroya-web)

Aceptado en #646. Familia única `/api/verificacion` (`GET`, `POST /documentos`, `DELETE /documentos/{id}`) del módulo `Verificacion` para las tres cuentas; las rutas `/api/proveedores/documentos*` quedan como adaptadores obsoletos hasta que la versión mínima permita retirarlas. Cierra la brecha de frescura de la selfie del proveedor y del operador (ADR 0046, punto 14).

| Fase | Qué | Estado |
|---|---|---|
| F-A | Mover documentos a `Verificacion` sin cambiar comportamiento | ✅ #660 (conserva `SujetosEquivalentes` del #658 como contrato `SujetosEquivalentesDeProveedor`; `RevisarDocumento` y `EliminarDocumento` ya no miran el `vence_en` guardado) |
| F-B | `prv_documentos` → `ver_documentos` | ✅ #664: índices, FK y CHECK renombrados con el prefijo `ver_documentos_`; `down()` simétrico e idempotente; el CI pasó `esquema-mariadb` contra MariaDB real. Pendiente: `docs/especificacion/marketplace.md:100` todavía nombra `prv_documentos` (se corrige en la F-C) |
| F-C | Rutas nuevas y permiso `proveedores.documento.cargar` también para el cliente | 🟡 en curso |
| F-D | Adaptadores obsoletos del proveedor | Pendiente |
| F-E | Evento `DocumentosDeSujetoActualizados` y reenvío automático para toda cuenta | Pendiente |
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
| 3 | Verificación única | Pendiente (espera F-C del ADR 0100) |
| 4 | Mis datos y una sola puerta HTTP | Pendiente |
| 5 | Preferencias de avisos (y PR gemelo del punto 5 del ADR 0099) | Pendiente (tras agroya #459) |
| 6 | Paleta: `ambarTexto`, ámbar en los cinco usos, fuera `naranjaMarca` y `ColoresCampo` sueltos | 🟡 agroya #463 en borrador con CI en verde; `ambarTexto` `#8A5A00` (claro cliente), `#6B4600` (claro operador), `#FFC547` (oscuro); espera que el dueño confirme el tono con las capturas de `docs/diseno/capturas/ambar/` |
| 7 | Chat compartido | 🟡 en curso |
| 8 | Un catálogo de componentes y alarma compartida | Pendiente |

## Arreglos fuera de fase

- **#658 — documentos del operador independiente (2026-12-21).** La app sube la selfie y la cédula con el sujeto `proveedor`, y la ficha única de Operadores (F5) aprobaba por el sujeto `operador`, sin documentos: «Aprobar» fallaba siempre con documentos incompletos. `SujetosEquivalentes` hace que, para un independiente, los documentos de cualquiera de sus dos sujetos cuenten para la persona en aprobación, ficha, reenvío, app y equipos. Sin cambio de contrato.
- **#663 — aprobación única del independiente (ADR 0096, punto 2).** Una sola acción aprueba al proveedor y a su operador, con las dos filas bloqueadas y un solo aviso. `GET /api/proveedores/mi` devuelve `categoria_habilitacion` (nullable) en las dos ramas. El alta demo (`AltaDeCuentasDemo::operadorAprobado`) aprueba con una sola llamada.
- **#668 — equipo automático del independiente (ADR 0101).** Un independiente aprobado, con su dron aprobado, no recibía solicitudes porque nada armaba su fila en `flo_equipos`. `GarantizaEquipoDeIndependiente` lo arma de forma idempotente al registrar el dron (`RegistrarDron`) y al aprobarlo (`ResolverAprobacionDron`); `CrearEquipo::ejecutarParaProveedor()` expone la misma regla con el proveedor ya resuelto. Comando de reparación `agroya:equipos-de-independientes [--simular]` para los datos existentes. El resto del ADR (documentos siempre como `operador`, sin licencia ni categoría de habilitación) queda escrito para otro encargo.
- **En curso:** la F-C del ADR 0100; `GET /api/cuenta/mis-datos` con `siguiente_paso` y `documentos_por_subir`, y la edición de `empresa`; la fase 7 del ADR 0060 (chat compartido); la reparación de agroya #459.
- **Pendiente de decisión del dueño:** cuánto más tolerante ser al aprobar clientes sin documentos (hoy se puede con el motivo de la oficina).

## Lecciones de la orquestación

- Revisar cada PR en GitHub (diff, CI) antes de darlo por bueno: dos agentes de tipo `frontend` reportaron como terminados PR con pruebas que nunca corrieron (F3 #644, F6 #648). Los de tipo `backend` entregaron con evidencia.
- Pedir en cada encargo la evidencia real (línea final de Pest, `gh pr checks`, estado del PR) y un límite a las esperas de CI.
- Vigilar a los agentes en curso; el que lleva más de 15 minutos sin avanzar se detiene y se reemplaza por uno con un encargo acotado.
- El vigilante mide el último movimiento de una rama por su reflog (`git log -g --format=%gd --date=unix`), no por la fecha del commit: una rama recién creada desde develop hereda la fecha del último commit de develop y parecería parada.
- Un agente sin Bash no puede crear ramas: no se le encarga escribir en el repo.
- Fallas locales del entorno que no son del cambio: claves de idioma devueltas en lugar del texto, `TypeError` en `FormRequest::attributes()`, tabla `jobs` ausente.
