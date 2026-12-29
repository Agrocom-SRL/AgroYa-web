# ADR 0116 — Acciones manuales sobre una cuenta: suspender, vetar, eliminar y escribirle

**Estado:** Aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Relacionada con:** ADR 0047 (eliminación), ADR 0066, ADR 0111.

## Decisión

1. Desde la página de la cuenta en Mercado › Calificaciones un administrador puede suspender, vetar, eliminar y escribirle. Cada acción tiene permiso propio (por defecto solo el Administrador), pide motivo o texto, queda en `ind_acciones` y en la bitácora, y nadie la aplica a sí mismo ni a una cuenta del panel. Ninguna ocurre sola.
2. **Suspender** usa el caso de uso de la ficha, indefinido o hasta una fecha. `cuentas:reactivar-suspendidas` (cada cinco minutos, idempotente) levanta las cumplidas.
3. **Vetar** suspende la cuenta, la deja sin acceso, cierra sus sesiones y aparatos, e impide registrar en cualquiera de las dos apps su celular, correo o documento. Con un trabajo en marcha no se puede. La respuesta al registro es neutra, con salida a Soporte, y no menciona el veto. Cambiar el celular o el correo de otra cuenta por uno vetado se rechaza igual.
4. Los identificadores se guardan **5 años** solo como HMAC-SHA256 con una clave propia derivada (HKDF, versión `v1`) de `VETOS_CLAVE` o, sin ella, de `APP_KEY`: celulares y documentos tienen pocos valores posibles y un hash simple se revierte. Luego `vetos:purgar` los borra, salvo renovación con motivo. Al cambiar la clave base, la anterior debe quedar en `APP_PREVIOUS_KEYS` para que los vetos sigan valiendo (ver `docs/seguridad/despliegue.md`). Eliminar la cuenta no los borra.
5. **Quitar el veto** borra las huellas y devuelve la cuenta (si no se eliminó) a como estaba antes: si ya estaba suspendida o bloqueada, sigue así.
6. **Eliminar** es solo tras un año sin actividad (`indicadores.dias_para_eliminar`, 365 días de calendario de La Paz desde la última actividad o, sin ninguna, desde el registro; no depende del color), sin trabajo en marcha, reclamo abierto ni penalización por decidir, escribiendo el nombre. Usa la anonimización de la eliminación propia, sin los 7 días de arrepentimiento, y no veta.
7. **Escribirle**: hasta 500 caracteres de texto plano, a la campana y como push (tipo `mensaje_del_administrador`); la persona responde por Ayuda y soporte.

8. Si la persona tiene cuenta en la otra app, al vetar se avisa, se enlaza y se ofrece vetarla también (casilla sin marcar).
9. Los vetos vigentes se consultan en «Vetos», también los de cuentas eliminadas, sin datos personales (número de cuenta, fechas, motivo y quién).

## Reglas de seguridad del veto y de la suspensión

- **Un solo control.** Todo celular, correo o documento que se escribe pasa por `VetosDeCuentas::exigirLibre`, enganchado al guardado de la cuenta y de la persona (más el registro, que puede reutilizar una persona). La oficina recibe un aviso explícito.
- **Respuesta neutra.** A las apps se les responde «No pudimos completar tu registro. Escríbenos a Soporte», sin código propio. Tras 3 rechazos de quien intenta (su cuenta, o en el registro su correo verificado, sin alias) se responde lo mismo sin consultar los vetos, durante 24 horas. No se bloquea por IP.
- **Huella.** Documento sin extensión departamental, separadores ni ceros a la izquierda, con el complemento; correo en minúsculas, sin `+alias` y sin puntos en Gmail. El dato se guarda como se escribió.
- **Reactivación programada.** Solo levanta la suspensión que se programó: otra rehabilitación o suspensión, un veto o un documento que empieza a faltar la anulan.
- **Cuenta eliminada.** Quitar su veto libera las huellas y no reactiva nada.
- **Desde el panel** no se elimina con un ticket de soporte, una solicitud o una oferta vigente sin cerrar; la eliminación que pide la persona no cambia.
- **Mensajes.** No se escribe a una vetada y hay un tope de 5 por hora y cuenta.

- **Carreras.** Vetar y eliminar toman la fila de la cuenta. Publicar y escribir a soporte corren con esa fila bloqueada (`cuenta.vigente`); ofertar, contraofertar y aceptar bloquean las cuentas de las dos partes, en orden de id y antes que la solicitud.

- **Archivos.** Al eliminar (panel o tarea diaria) el disco no se toca hasta confirmar la base; las rutas quedan en un trabajo en cola con reintentos y, si falla del todo, se avisa `eliminacion_fallida`.

### Riesgo que queda

El celular y el documento no se verifican (ADR 0089): lo único verificado en el registro es el correo. Quien tenga un dato ajeno puede saber que algo impidió el registro y deducir que está vetado; cada correo real nuevo, con su código, le da 3 intentos más. `bootstrap/app.php` confía en cualquier proxy, así que la IP de `X-Forwarded-For` es falsificable: los límites que dependen de ella (`registro-publico`, verificación de celular o correo, ingreso y los `throttle` sin sesión) se pueden esquivar.

## Por decidir

- El veto suspende en vez de dar de baja (decisión del dueño): la baja no tiene vuelta y «Quitar veto» la necesita.
- El motivo es texto libre: quien veta no debe escribir en él datos de la persona.
- Las frases públicas sobre conservación deben actualizarse para mencionar la huella de 5 años.
