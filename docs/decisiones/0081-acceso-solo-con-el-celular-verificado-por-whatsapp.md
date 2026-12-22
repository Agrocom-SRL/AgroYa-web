# ADR 0081 — Acceso a las apps solo con el celular verificado por WhatsApp

> **Retirado:** el dueño descartó SMS y WhatsApp el 2026-12-21; rige el [ADR 0089](0089-acceso-solo-con-codigo-por-correo.md). Lo que este ADR dice del código por SMS o por WhatsApp se conserva solo como historia.

> **Reemplazada por el [ADR 0086](0086-codigo-de-verificacion-por-sms-o-por-correo-sin-whatsapp.md) el 2026-12-16** en todo lo referido a WhatsApp: el producto ya no usa WhatsApp ni Meta. El texto de abajo se conserva como registro histórico.

**Estado:** Reemplazada por el [ADR 0082](0082-verificacion-del-celular-por-codigo-de-whatsapp-y-registro-sin-contrasena.md) el 2026-12-14, que absorbe esta propuesta con el envío normal del código por WhatsApp, el registro sin usuario ni contraseña y las etapas que fijó el dueño · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0071 (verificación del teléfono por WhatsApp «a la inversa»), ADR 0046 (cuentas separadas por app, códigos y verificación), ADR 0079 (WhatsApp Business en Integraciones), ADR 0004 (acceso del panel). Puesta en marcha y costos de WhatsApp: ADR 0071 (secciones «Puesta en marcha» y «Enmienda 2026-12-10: costos»). Contraparte en la app: ADR 0044 de `AgroYa` (`docs/decisiones/0044-acceso-solo-con-el-celular-verificado-por-whatsapp.md`).

## Contexto

Hoy una cuenta de app entra con usuario (o teléfono verificado) y contraseña, recupera el acceso con un código al correo de respaldo y, desde el ADR 0071, verifica su celular antes de crear la cuenta enviando un código por WhatsApp al número de la empresa. La contraseña es un paso de más para personas que entran desde el celular en el campo, se olvida, y obliga a mantener «Olvidé mi contraseña», el restablecimiento y la comprobación del correo en el registro.

La verificación inversa ya prueba algo más fuerte que la contraseña: que quien escribe tiene en la mano el celular de la cuenta, autenticado por WhatsApp. El dueño decidió que sea el único método de acceso de las apps.

## Decisión (propuesta)

1. **Una sola entrada por celular.** Las apps de cliente y de operador dejan de pedir usuario y contraseña. La persona escribe su número y pasa la verificación inversa del ADR 0071 (código de 6 dígitos que envía por WhatsApp al número de verificación; el webhook comprueba que el remitente es el teléfono declarado; la app sondea). Con la verificación hecha, **el servidor decide** y responde uno de tres resultados:
   1. **El número tiene cuenta del tipo de la app:** inicia sesión (entrega el token de dispositivo, como hoy `POST /api/auth/token`).
   2. **El número no está en el sistema:** entrega el `token_de_verificacion` y la app ofrece registrarse; el registro sigue como en el ADR 0071 (el teléfono sale del token).
   3. **La cuenta existe pero el registro quedó incompleto** (solo los datos básicos, sin documentos): inicia sesión sobre esa cuenta y la sesión indica lo que falta (`falta`), para que la persona complete su información en lugar de registrarse de nuevo.

   El tipo de cuenta lo fija la app que llama (`app`); el teléfono es único por tipo de cuenta (ADR 0071, punto 10), así que un número identifica a lo sumo una cuenta por app.
2. **Lo que desaparece en las apps:** el login con usuario y contraseña, «Olvidé mi contraseña» y el restablecimiento de la contraseña, y la comprobación del correo como paso del registro. Se retiran recién en la etapa 4 (ver «Plan por etapas»).
3. **Cambio de número con el correo.** Si la persona perdió el chip y ya no recibe nada en el número viejo, la verificación inversa no sirve (nadie puede enviar desde ese número) y aceptar el número nuevo sin más permitiría robar cuentas. El cambio se hace así: la persona identifica su cuenta, el servidor envía un código a su **correo verificado**, la persona lo ingresa en la app y eso habilita verificar por WhatsApp inverso el **número nuevo**, que queda asociado a la cuenta existente. La cuenta se recupera con sus datos, su verificación de identidad y su historial. Se cierran las sesiones anteriores y se avisa al correo.
4. **Datos del perfil: una edición y después ticket.** La persona carga sus datos en el registro y después puede editarlos **una sola vez**, esté aprobada o no. Usada esa edición, el perfil queda bloqueado: para volver a editarlo abre un ticket de soporte y el administrador le habilita la edición desde el panel (una nueva edición única). El servidor guarda y aplica el estado; la app solo lo muestra.
5. **El servidor decide.** El resultado de la entrada, si la cuenta puede editar su perfil, si el cambio de número está habilitado y lo que falta en el registro los entrega la API; la app no replica estas reglas.
6. **El panel no cambia.** Las cuentas `panel` siguen entrando con usuario y contraseña (ADR 0004); este cambio es solo para las cuentas de las apps.

## Pendiente de decidir

Cada punto lleva entre paréntesis la recomendación.

- **El correo no desaparece: cambia de papel.** Deja de ser un paso para entrar y pasa a ser el respaldo para recuperar la cuenta. Sin un correo verificado de antes no hay forma segura de recuperar una cuenta cuyo número se perdió. (Recomendado: correo obligatorio en el registro y verificado con un código, aunque no se use para entrar. Alternativa: correo opcional y, sin él, recuperación por ticket con el documento de identidad revisado por el administrador.)
- **Reciclaje de números por las operadoras** (Entel, Tigo, Viva): un número reasignado puede quedar en manos de otra persona, que podría entrar a la cuenta anterior. (Recomendado: si la cuenta lleva mucho tiempo sin uso o entra desde un dispositivo nuevo, exigir además el código del correo; aviso al correo en cada ingreso desde un dispositivo nuevo.)
- **Dependencia de Meta y WhatsApp:** si el canal falla, nadie entra. (Recomendado: respaldo con un código al correo verificado; SMS como alternativa de pago.)
- **Revisión de Apple y Google:** los revisores necesitan una cuenta de prueba y no pueden enviar un WhatsApp. (Recomendado: un número de revisión con código fijo, configurable en el panel y deshabilitable.)
- **Panel del administrador:** sigue con usuario y contraseña; el cambio es solo para las apps. (Recomendado: así.)
- **Operadores creados por la oficina desde el panel.** (Recomendado: también entran con su celular; la oficina registra el número al darlos de alta y el primer ingreso lo verifica.)
- **Cuentas existentes y apps publicadas.** La transición va detrás de un interruptor del servidor: mientras esté apagado, el login con usuario y contraseña sigue igual para las apps publicadas. Falta decidir qué pasa si dos cuentas comparten el número: el teléfono es único por tipo de cuenta (ADR 0071, punto 10), así que el caso posible es una cuenta de cliente y una de proveedor con el mismo número, que se resuelve por la `app` que llama; cualquier duplicado heredado dentro de un mismo tipo debe depurarse antes de encender el interruptor. (Recomendado: un informe en el panel de las cuentas sin teléfono verificado o con conflicto antes de encenderlo.)
- **Duración de la sesión sin contraseña.** Hoy un token caducado se recupera con la contraseña. (Recomendado: token de dispositivo de larga vida con renovación, como `POST /api/auth/renovar`; nueva verificación por WhatsApp al caducar o al cambiar de dispositivo.)
- **Mensajes al número de verificación que no traen un código:** hoy se ignoran sin responder. (Recomendado: respuesta automática «Este número es solo para verificar tu cuenta. Para atención escríbenos al <número de atención>», con el número de atención configurable en el panel y dentro del límite por remitente del ADR 0071, punto 5. Esa respuesta también es un mensaje de servicio con costo: cuenta para el cupo de 1.000 al mes y, por encima, Meta la cobra.)
- **Costo de las respuestas y método de pago.** Desde el 1/10/2026 Meta cobra cada mensaje de servicio por encima de 1.000 al mes y por número, y exige un método de pago para seguir enviando (ADR 0071, «Enmienda 2026-12-10: costos»). Con el acceso por celular, cada ingreso sería una verificación y, con respuesta, un mensaje de servicio. (Recomendado: sin respuesta por WhatsApp hasta tener el volumen claro; la app avanza sola.)
- **Cuenta de Meta definitiva.** La configurada el 2026-12-10 (app «AgroYa», portfolio comercial «fe.rnande2892») es de prueba. La definitiva necesita el portfolio comercial y los datos de facturación de la empresa (nombre del negocio, dirección, fin comercial, moneda y método de pago). (Recomendado: crearla a nombre de la empresa antes de encender el interruptor de la etapa 1.)

## Plan por etapas

0. **Diseño:** este ADR y el 0044 de la app.
1. **Entrada única por celular** detrás del interruptor del servidor (apagado por defecto). Con el interruptor apagado nada cambia para las apps publicadas.
2. **Cambio de número y recuperación por correo.**
3. **Edición única del perfil y ticket de habilitación** desde el panel.
4. **Retiro** del login con usuario y contraseña en las apps, del restablecimiento de la contraseña y de la comprobación del correo como paso del registro, solo cuando el dueño lo indique.

El entorno local de pruebas del dueño (el Docker y el APK actuales) no se actualiza con estas etapas hasta que él lo autorice. Para probar el flujo nuevo se usa un stack aparte.

## Consecuencias

- Habrá endpoints nuevos (entrada por celular, cambio de número con el correo, estado de edición del perfil y su habilitación en el panel) que se definen primero en `docs/api/openapi.yaml`; la app no entra a `develop` antes que ellos.
- `docs/seguridad/autenticacion.md` (contraseña, recuperación, cambio de teléfono, vigencia de los tokens) se actualiza en cada etapa que lo toque.
- El número de verificación de WhatsApp pasa a ser crítico para entrar a las apps: su disponibilidad y su respaldo importan tanto como el servidor.
- El correo verificado se vuelve el único camino seguro de recuperación de una cuenta.
